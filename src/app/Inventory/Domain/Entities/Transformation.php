<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Inventory\Domain\ValueObjects\TransformationIdValueObject;
use DateTimeImmutable;

/**
 * Laboratory transformation. Legacy rows keep serializedStockId; new rows use
 * sourcePartInstanceId/targetPartInstanceId and explicit stock movements.
 */
final class Transformation
{
    private function __construct(
        private TransformationIdValueObject $id,
        private ?SerializedStockIdValueObject $serializedStockId,
        private LocationIdValueObject $laboratoryId,
        private UserIdValueObject $performedById,
        private ProductIdValueObject $originalProductId,
        private ?ProductIdValueObject $newProductId,
        private ?StockSerialNumberValueObject $originalSerialNumber,
        private ?StockSerialNumberValueObject $newSerialNumber,
        private ?string $notes,
        private DateTimeImmutable $createdAt,
        private ?PartInstanceIdValueObject $sourcePartInstanceId = null,
        private ?PartInstanceIdValueObject $targetPartInstanceId = null,
        private int $sourceReconditionCount = 0,
        private int $targetReconditionCount = 0,
        private ?string $stockOutMovementId = null,
        private ?string $stockInMovementId = null,
        private ?string $reason = null,
        private array $evidenceIds = [],
    ) {
        if ($serializedStockId === null && $sourcePartInstanceId === null) {
            throw new InventoryDomainException('A transformation requires a source stock or part instance.');
        }

        if ($targetReconditionCount !== $sourceReconditionCount + 1) {
            throw new InventoryDomainException('Target recondition count must be source count plus one.');
        }
    }

    public static function record(
        TransformationIdValueObject $id,
        SerializedStockIdValueObject $serializedStockId,
        LocationIdValueObject $laboratoryId,
        UserIdValueObject $performedById,
        ProductIdValueObject $originalProductId,
        ?ProductIdValueObject $newProductId,
        ?StockSerialNumberValueObject $originalSerialNumber,
        ?StockSerialNumberValueObject $newSerialNumber,
        ?string $notes = null,
    ): self {
        return new self(
            id: $id,
            serializedStockId: $serializedStockId,
            laboratoryId: $laboratoryId,
            performedById: $performedById,
            originalProductId: $originalProductId,
            newProductId: $newProductId,
            originalSerialNumber: $originalSerialNumber,
            newSerialNumber: $newSerialNumber,
            notes: $notes,
            createdAt: new DateTimeImmutable(),
            sourceReconditionCount: 0,
            targetReconditionCount: 1,
        );
    }

    /** @param list<string> $evidenceIds */
    public static function recordPartTransformation(
        TransformationIdValueObject $id,
        PartInstanceIdValueObject $sourcePartInstanceId,
        PartInstanceIdValueObject $targetPartInstanceId,
        LocationIdValueObject $laboratoryId,
        UserIdValueObject $performedById,
        ProductIdValueObject $originalProductId,
        ProductIdValueObject $newProductId,
        StockSerialNumberValueObject $originalSerialNumber,
        StockSerialNumberValueObject $newSerialNumber,
        int $sourceReconditionCount,
        string $stockOutMovementId,
        string $stockInMovementId,
        string $reason,
        array $evidenceIds = [],
    ): self {
        return new self(
            id: $id,
            serializedStockId: null,
            laboratoryId: $laboratoryId,
            performedById: $performedById,
            originalProductId: $originalProductId,
            newProductId: $newProductId,
            originalSerialNumber: $originalSerialNumber,
            newSerialNumber: $newSerialNumber,
            notes: null,
            createdAt: new DateTimeImmutable(),
            sourcePartInstanceId: $sourcePartInstanceId,
            targetPartInstanceId: $targetPartInstanceId,
            sourceReconditionCount: $sourceReconditionCount,
            targetReconditionCount: $sourceReconditionCount + 1,
            stockOutMovementId: $stockOutMovementId,
            stockInMovementId: $stockInMovementId,
            reason: $reason,
            evidenceIds: $evidenceIds,
        );
    }

    public function id(): TransformationIdValueObject
    {
        return $this->id;
    }

    public function serializedStockId(): ?SerializedStockIdValueObject
    {
        return $this->serializedStockId;
    }

    public function sourcePartInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->sourcePartInstanceId;
    }

    public function targetPartInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->targetPartInstanceId;
    }

    public function laboratoryId(): LocationIdValueObject
    {
        return $this->laboratoryId;
    }

    public function performedById(): UserIdValueObject
    {
        return $this->performedById;
    }

    public function originalProductId(): ProductIdValueObject
    {
        return $this->originalProductId;
    }

    public function newProductId(): ?ProductIdValueObject
    {
        return $this->newProductId;
    }

    public function originalSerialNumber(): ?StockSerialNumberValueObject
    {
        return $this->originalSerialNumber;
    }

    public function newSerialNumber(): ?StockSerialNumberValueObject
    {
        return $this->newSerialNumber;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    public function sourceReconditionCount(): int
    {
        return $this->sourceReconditionCount;
    }

    public function targetReconditionCount(): int
    {
        return $this->targetReconditionCount;
    }

    public function stockOutMovementId(): ?string
    {
        return $this->stockOutMovementId;
    }

    public function stockInMovementId(): ?string
    {
        return $this->stockInMovementId;
    }

    /** @return list<string> */
    public function evidenceIds(): array
    {
        return $this->evidenceIds;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function changedProduct(): bool
    {
        return $this->newProductId !== null;
    }

    public function changedSerial(): bool
    {
        return $this->newSerialNumber !== null;
    }
}
