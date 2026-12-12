<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\AllocateLandedCost;

use App\Inventory\Application\Exception\CostLayerNotFoundException;
use App\Inventory\Application\Exception\LandedCostNotFoundException;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Entities\CostLayerAdjustment;
use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Inventory\Domain\Exceptions\InvalidLandedCostException;
use App\Inventory\Domain\Repositories\CostLayerAdjustmentRepositoryInterface;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerAdjustmentIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class AllocateLandedCostHandler
{
    public function __construct(
        private LandedCostRepositoryInterface $landedCostRepository,
        private CostLayerRepositoryInterface $costLayerRepository,
        private CostLayerAdjustmentRepositoryInterface $adjustmentRepository,
        private EntryRepositoryInterface $entryRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(AllocateLandedCostCommand $command): LandedCost
    {
        $landedCost = $this->landedCostRepository->findById(new LandedCostIdValueObject($command->landedCostId))
            ?? throw LandedCostNotFoundException::withId($command->landedCostId);

        if ($landedCost->isAllocated()) {
            return $landedCost;
        }

        if ($landedCost->isCancelled()) {
            throw InvalidLandedCostException::alreadyCancelled();
        }

        $layers = $this->costLayerRepository->findByEntry($landedCost->entryId());

        if ($layers === []) {
            throw CostLayerNotFoundException::withoutLayers((string) $landedCost->entryId());
        }

        $method = $this->resolveMethod($command->method, $landedCost);

        if ($landedCost->isRecoverableTax()) {
            $landedCost->markAllocated(new DateTimeImmutable());
            $this->landedCostRepository->save($landedCost);

            return $landedCost;
        }

        $this->distribute($landedCost, $layers, $method);

        $landedCost->markAllocated(new DateTimeImmutable());
        $this->landedCostRepository->save($landedCost);

        return $landedCost;
    }

    private function resolveMethod(?string $method, LandedCost $landedCost): CostAllocationMethod
    {
        if ($method === null || trim($method) === '') {
            return $landedCost->allocationMethod();
        }

        return CostAllocationMethod::tryFrom(trim($method))
            ?? throw new \InvalidArgumentException(sprintf('Método de asignación inválido: "%s".', $method));
    }

    /**
     * @param CostLayer[] $layers
     */
    private function distribute(LandedCost $landedCost, array $layers, CostAllocationMethod $method): void
    {
        $totalCents = (int) round((float) $landedCost->baseAmount() * 100);
        $weights    = array_map(
            static fn (CostLayer $layer): float => self::weight($layer, $method),
            $layers,
        );
        $totalWeight = array_sum($weights);

        if ($totalWeight <= 0.0) {
            return;
        }

        $entry = $this->entryRepository->findById($landedCost->entryId());
        $createdBy = $entry?->createdBy();

        $assignedCents = 0;
        $lastIndex     = array_key_last($layers);

        foreach ($layers as $index => $layer) {
            $isLast = $index === $lastIndex;
            $shareCents = $isLast
                ? $totalCents - $assignedCents
                : (int) round($totalCents * ($weights[$index] / $totalWeight), 0, PHP_ROUND_HALF_UP);

            $assignedCents += $shareCents;
            $share = number_format($shareCents / 100, 2, '.', '');

            if ($layer->hasRemaining()) {
                $layer->allocateLandedCost($share);
                $this->costLayerRepository->save($layer);

                continue;
            }

            if ($createdBy === null) {
                continue;
            }

            $previous = $layer->landedUnitCost();
            $new = number_format(
                round((float) $previous + ((float) $share / max(1, $layer->receivedQuantity())), 2, PHP_ROUND_HALF_UP),
                2,
                '.',
                '',
            );

            $adjustment = CostLayerAdjustment::create(
                id: new CostLayerAdjustmentIdValueObject($this->idGenerator->generate()),
                costLayerId: $layer->id(),
                landedCostId: $landedCost->id(),
                quantity: $layer->receivedQuantity(),
                previousLandedUnitCost: $previous,
                newLandedUnitCost: $new,
                amount: $share,
                reason: 'Costo de importación asignado después del consumo.',
                createdBy: $createdBy,
            );

            $this->adjustmentRepository->save($adjustment);
        }
    }

    private static function weight(CostLayer $layer, CostAllocationMethod $method): float
    {
        return match ($method) {
            CostAllocationMethod::BY_VALUE    => (float) $layer->baseUnitCost() * $layer->receivedQuantity(),
            CostAllocationMethod::BY_WEIGHT   => (float) $layer->receivedQuantity(),
            CostAllocationMethod::BY_QUANTITY => (float) $layer->receivedQuantity(),
        };
    }
}
