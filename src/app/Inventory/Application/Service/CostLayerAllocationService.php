<?php

declare(strict_types=1);

namespace App\Inventory\Application\Service;

use App\Inventory\Application\Exception\CostLayerNotFoundException;
use App\Inventory\Application\Exception\InsufficientCostLayerQuantityException;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Enums\CostLayerSource;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class CostLayerAllocationService
{
    public function __construct(
        private CostLayerRepositoryInterface $costLayerRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    /**
     * Consume capas FIFO para un producto. Devuelve la cantidad consumida.
     * Si el producto no tiene capas (stock legacy), no falla y devuelve 0.
     */
    public function consume(
        ProductIdValueObject $productId,
        int $quantity,
        string $reference,
        DateTimeImmutable $occurredAt,
    ): int {
        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La cantidad a consumir debe ser mayor que cero.');
        }

        $layers = $this->costLayerRepository->findOpenByProductForFifo($productId);
        $available = array_sum(array_map(static fn (CostLayer $layer): int => $layer->remainingQuantity(), $layers));

        if ($available === 0) {
            return 0;
        }

        if ($available < $quantity) {
            throw InsufficientCostLayerQuantityException::forProduct((string) $productId, $available, $quantity);
        }

        $remaining = $quantity;

        foreach ($layers as $layer) {
            if ($remaining === 0) {
                break;
            }

            $take = min($remaining, $layer->remainingQuantity());
            $layer->consume($take);
            $this->costLayerRepository->save($layer);
            $remaining -= $take;
        }

        return $quantity - $remaining;
    }

    public function transform(
        CostLayerIdValueObject $sourceLayerId,
        ProductIdValueObject $targetProductId,
        ?PartInstanceIdValueObject $targetPartInstanceId,
        string $reference,
        DateTimeImmutable $occurredAt,
    ): CostLayer {
        $source = $this->costLayerRepository->findById($sourceLayerId)
            ?? throw CostLayerNotFoundException::withId((string) $sourceLayerId);

        $quantity = $source->remainingQuantity();

        if ($quantity <= 0) {
            throw new \InvalidArgumentException('La capa origen no tiene cantidad disponible para transformar.');
        }

        $target = CostLayer::create(
            id: new CostLayerIdValueObject($this->idGenerator->generate()),
            entryId: null,
            entryItemId: null,
            productId: $targetProductId,
            partInstanceId: $targetPartInstanceId,
            receivedQuantity: $quantity,
            unitCost: $source->unitCost(),
            currency: $source->currency(),
            exchangeRate: $source->exchangeRate(),
            receivedAt: $occurredAt,
            source: CostLayerSource::ADJUSTMENT,
        );

        $source->consume($quantity);
        $this->costLayerRepository->save($source);
        $this->costLayerRepository->save($target);

        return $target;
    }
}
