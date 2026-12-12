<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartInstance;

final readonly class PartInstanceResponse
{
    public function __construct(
        public string $id,
        public string $productId,
        public string $serial,
        public string $currentRevisionId,
        public string $conditionInternal,
        public string $conditionCommercial,
        public int $reconditionCount,
        public int $maxReconditionSnapshot,
        public int $failureCount,
        public string $status,
        public ?string $currentLocationId,
        public ?string $currentTerminalAssignmentId,
        public ?string $sourcePartInstanceId,
        public ?string $sourceSerializedStockId,
        public ?string $overrideGrantedAt,
        public ?string $overrideGrantedBy,
        public string $createdAt,
        public string $updatedAt,
        public ?string $removedAt,
    ) {
    }

    public static function fromEntity(PartInstance $part): self
    {
        return new self(
            id:                           (string) $part->id(),
            productId:                    (string) $part->productId(),
            serial:                       $part->serial(),
            currentRevisionId:            (string) $part->currentRevisionId(),
            conditionInternal:            $part->conditionInternal()->value,
            conditionCommercial:          $part->conditionCommercial()->value,
            reconditionCount:             $part->reconditionCount(),
            maxReconditionSnapshot:       $part->maxReconditionSnapshot(),
            failureCount:                 $part->failureCount(),
            status:                       $part->status()->value,
            currentLocationId:            $part->currentLocationId() !== null ? (string) $part->currentLocationId() : null,
            currentTerminalAssignmentId:  $part->currentTerminalAssignmentId(),
            sourcePartInstanceId:         $part->sourcePartInstanceId() !== null ? (string) $part->sourcePartInstanceId() : null,
            sourceSerializedStockId:      $part->sourceSerializedStockId() !== null ? (string) $part->sourceSerializedStockId() : null,
            overrideGrantedAt:            $part->overrideGrantedAt()?->format('Y-m-d H:i:s'),
            overrideGrantedBy:            $part->overrideGrantedBy() !== null ? (string) $part->overrideGrantedBy() : null,
            createdAt:                    $part->createdAt()->format('Y-m-d H:i:s'),
            updatedAt:                    $part->updatedAt()->format('Y-m-d H:i:s'),
            removedAt:                    $part->removedAt()?->format('Y-m-d H:i:s'),
        );
    }
}
