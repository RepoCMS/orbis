<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\CostLayer;

final readonly class CostLayerResponse
{
    public function __construct(
        public string $id,
        public ?string $entryId,
        public ?string $entryItemId,
        public string $productId,
        public ?string $partInstanceId,
        public int $receivedQuantity,
        public int $remainingQuantity,
        public string $unitCost,
        public string $allocatedLandedCost,
        public string $landedUnitCost,
        public string $currency,
        public string $exchangeRate,
        public string $baseUnitCost,
        public string $receivedAt,
        public string $status,
        public string $source,
        public string $createdAt,
    ) {
    }

    public static function fromEntity(CostLayer $costLayer): self
    {
        return new self(
            id:                (string) $costLayer->id(),
            entryId:           $costLayer->entryId() !== null ? (string) $costLayer->entryId() : null,
            entryItemId:       $costLayer->entryItemId() !== null ? (string) $costLayer->entryItemId() : null,
            productId:         (string) $costLayer->productId(),
            partInstanceId:    $costLayer->partInstanceId() !== null ? (string) $costLayer->partInstanceId() : null,
            receivedQuantity:  $costLayer->receivedQuantity(),
            remainingQuantity: $costLayer->remainingQuantity(),
            unitCost:          $costLayer->unitCost(),
            allocatedLandedCost: $costLayer->allocatedLandedCost(),
            landedUnitCost:    $costLayer->landedUnitCost(),
            currency:          $costLayer->currency(),
            exchangeRate:      $costLayer->exchangeRate(),
            baseUnitCost:      $costLayer->baseUnitCost(),
            receivedAt:        $costLayer->receivedAt()->format('Y-m-d'),
            status:            $costLayer->status()->value,
            source:            $costLayer->source()->value,
            createdAt:         $costLayer->createdAt()->format('Y-m-d H:i:s'),
        );
    }
}
