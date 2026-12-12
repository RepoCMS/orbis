<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartCostLayer;

use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Enums\CostLayerSource;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class RegisterPartCostLayerHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private CostLayerRepositoryInterface $costLayerRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(RegisterPartCostLayerCommand $command): CostLayer
    {
        $productId = new ProductIdValueObject($command->productId);
        $product = $this->productRepository->findById($productId)
            ?? throw ProductNotFoundException::withId($command->productId);

        $source = CostLayerSource::tryFrom($command->source)
            ?? throw new \InvalidArgumentException(sprintf('Origen de capa inválido: "%s".', $command->source));

        if ($source === CostLayerSource::RECEIPT) {
            throw new \InvalidArgumentException('El origen receipt solo se crea al confirmar una entrada.');
        }

        if ($command->evidenceIds === []) {
            throw new \InvalidArgumentException('La evidencia es obligatoria para crear una capa manual o de ajuste.');
        }

        if ($product->isSerialized() && $command->partInstanceId === null) {
            throw new \InvalidArgumentException('Una capa de producto serializado requiere partInstanceId.');
        }

        if (!$product->isSerialized() && $command->partInstanceId !== null) {
            throw new \InvalidArgumentException('Una capa de producto no serializado no permite partInstanceId.');
        }

        $costLayer = CostLayer::create(
            id: new CostLayerIdValueObject($this->idGenerator->generate()),
            entryId: $command->entryId !== null ? new EntryIdValueObject($command->entryId) : null,
            entryItemId: $command->entryItemId !== null ? new EntryItemIdValueObject($command->entryItemId) : null,
            productId: $productId,
            partInstanceId: $command->partInstanceId !== null
                ? new PartInstanceIdValueObject($command->partInstanceId)
                : null,
            receivedQuantity: $command->quantity,
            unitCost: $command->unitCost,
            currency: $command->currency,
            exchangeRate: $command->exchangeRate,
            receivedAt: $command->receivedAt,
            source: $source,
        );

        $this->costLayerRepository->save($costLayer);

        return $costLayer;
    }
}
