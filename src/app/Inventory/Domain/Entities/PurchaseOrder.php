<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\PurchaseOrderStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use DateTimeImmutable;

final class PurchaseOrder
{
    private function __construct(
        private PurchaseOrderIdValueObject $id,
        private string $reference,
        private PurchaseOrderStatus $status,
        private ?string $notes,
        private UserIdValueObject $createdBy,
        private DateTimeImmutable $createdAt,
        private ?SupplierIdValueObject $supplierId = null,
        private ?string $externalReference = null,
        private string $currency = 'USD',
        private ?string $exchangeRate = null,
        private ?string $incoterm = null,
        private ?DateTimeImmutable $orderedAt = null,
        private ?DateTimeImmutable $expectedAt = null,
        private ?DateTimeImmutable $sentAt = null,
        private ?DateTimeImmutable $closedAt = null,
    ) {
    }

    public static function create(
        PurchaseOrderIdValueObject $id,
        string $reference,
        ?string $notes,
        UserIdValueObject $createdBy,
        ?SupplierIdValueObject $supplierId = null,
        string $currency = 'USD',
        ?string $exchangeRate = null,
        ?string $externalReference = null,
        ?string $incoterm = null,
        ?DateTimeImmutable $expectedAt = null,
    ): self {
        return self::build(
            id: $id,
            reference: $reference,
            status: PurchaseOrderStatus::OPEN,
            notes: $notes,
            createdBy: $createdBy,
            supplierId: $supplierId,
            currency: $currency,
            exchangeRate: $exchangeRate,
            externalReference: $externalReference,
            incoterm: $incoterm,
            expectedAt: $expectedAt,
        );
    }

    public static function createDraft(
        PurchaseOrderIdValueObject $id,
        SupplierIdValueObject $supplierId,
        string $reference,
        ?string $notes,
        UserIdValueObject $createdBy,
        string $currency = 'USD',
        ?string $exchangeRate = null,
        ?string $externalReference = null,
        ?string $incoterm = null,
        ?DateTimeImmutable $expectedAt = null,
    ): self {
        return self::build(
            id: $id,
            reference: $reference,
            status: PurchaseOrderStatus::DRAFT,
            notes: $notes,
            createdBy: $createdBy,
            supplierId: $supplierId,
            currency: $currency,
            exchangeRate: $exchangeRate,
            externalReference: $externalReference,
            incoterm: $incoterm,
            expectedAt: $expectedAt,
        );
    }

    public function id(): PurchaseOrderIdValueObject
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function status(): PurchaseOrderStatus
    {
        return $this->status;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function createdBy(): UserIdValueObject
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function supplierId(): ?SupplierIdValueObject
    {
        return $this->supplierId;
    }

    public function externalReference(): ?string
    {
        return $this->externalReference;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function exchangeRate(): ?string
    {
        return $this->exchangeRate;
    }

    public function incoterm(): ?string
    {
        return $this->incoterm;
    }

    public function orderedAt(): ?DateTimeImmutable
    {
        return $this->orderedAt;
    }

    public function expectedAt(): ?DateTimeImmutable
    {
        return $this->expectedAt;
    }

    public function sentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function send(?DateTimeImmutable $sentAt = null): void
    {
        if ($this->status === PurchaseOrderStatus::OPEN) {
            return;
        }

        if ($this->status !== PurchaseOrderStatus::DRAFT) {
            throw new InventoryDomainException('Only draft purchase orders can be sent.');
        }

        $this->status = PurchaseOrderStatus::OPEN;
        $this->sentAt = $sentAt ?? new DateTimeImmutable();
    }

    public function markPartial(): void
    {
        $this->status = PurchaseOrderStatus::PARTIAL;
    }

    public function markCompleted(): void
    {
        $this->status = PurchaseOrderStatus::COMPLETED;
    }

    public function update(string $reference, ?string $notes): void
    {
        $this->reference = trim($reference);
        $this->notes = $notes;
    }

    public function cancel(): void
    {
        $this->status = PurchaseOrderStatus::CANCELLED;
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseOrderStatus::DRAFT;
    }

    public function canReceive(): bool
    {
        return $this->status === PurchaseOrderStatus::OPEN
            || $this->status === PurchaseOrderStatus::PARTIAL;
    }

    public function isOpen(): bool
    {
        return $this->status === PurchaseOrderStatus::OPEN;
    }

    public function isCompleted(): bool
    {
        return $this->status === PurchaseOrderStatus::COMPLETED;
    }

    public function isClosed(): bool
    {
        return $this->status === PurchaseOrderStatus::CLOSED;
    }

    public function isCancelled(): bool
    {
        return $this->status === PurchaseOrderStatus::CANCELLED;
    }

    private static function build(
        PurchaseOrderIdValueObject $id,
        string $reference,
        PurchaseOrderStatus $status,
        ?string $notes,
        UserIdValueObject $createdBy,
        ?SupplierIdValueObject $supplierId,
        string $currency,
        ?string $exchangeRate,
        ?string $externalReference,
        ?string $incoterm,
        ?DateTimeImmutable $expectedAt,
    ): self {
        $reference = trim($reference);

        if ($reference === '') {
            throw new InventoryDomainException('Purchase order reference cannot be empty.');
        }

        $currency = strtoupper(trim($currency));

        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InventoryDomainException('Purchase order currency must be a three-letter ISO 4217 code.');
        }

        $exchangeRate = self::normalizeExchangeRate($exchangeRate);

        if ($currency !== 'USD' && $exchangeRate === null) {
            throw new InventoryDomainException('Exchange rate is required for non-USD purchase orders.');
        }

        $now = new DateTimeImmutable();

        return new self(
            id: $id,
            reference: $reference,
            status: $status,
            notes: $notes,
            createdBy: $createdBy,
            createdAt: $now,
            supplierId: $supplierId,
            externalReference: $externalReference,
            currency: $currency,
            exchangeRate: $exchangeRate,
            incoterm: $incoterm,
            orderedAt: $now,
            expectedAt: $expectedAt,
        );
    }

    private static function normalizeExchangeRate(?string $exchangeRate): ?string
    {
        if ($exchangeRate === null) {
            return null;
        }

        $normalized = trim($exchangeRate);

        if ($normalized === '') {
            return null;
        }

        if (!preg_match('/^\d+(\.\d{1,6})?$/', $normalized)) {
            throw new InventoryDomainException('Exchange rate must be a positive number with up to six decimals.');
        }

        return $normalized;
    }
}
