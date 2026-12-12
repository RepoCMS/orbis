<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\PurchaseOrderItemStatus;
use App\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Inventory\Domain\Exceptions\InvalidPurchaseOrderReceiptException;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use DateTimeImmutable;

/**
 * Línea de un producto dentro de una PurchaseOrder.
 * Registra qué se ordenó (quantityOrdered) y cuánto ha llegado (quantityReceived).
 */
final class PurchaseOrderItem
{
    private PurchaseOrderItemStatus $status;

    public function __construct(
        private PurchaseOrderItemIdValueObject $id,
        private PurchaseOrderIdValueObject $purchaseOrderId,
        private ProductIdValueObject $productId,
        private int $quantityOrdered,
        private int $quantityReceived,
        private ?PartNumberRevisionIdValueObject $partNumberRevisionId = null,
        private ?string $description = null,
        private ?string $unitPrice = null,
        private ?string $discount = null,
        private ?string $taxRate = null,
        private ?DateTimeImmutable $expectedAt = null,
        ?PurchaseOrderItemStatus $status = null,
        private ?string $notes = null,
        private ?DateTimeImmutable $backorderExpectedAt = null,
        private ?DateTimeImmutable $backorderClosedAt = null,
        private ?string $backorderCloseReason = null,
    ) {
        $this->description = self::normalizeOptionalText($description, 255, 'Item description');
        $this->unitPrice = self::normalizeAmount($unitPrice, 'Unit price');
        $this->discount = self::normalizeAmount($discount, 'Discount');
        $this->taxRate = self::normalizeTaxRate($taxRate);
        $this->notes = self::normalizeOptionalText($notes, 500, 'Item notes');
        $this->backorderCloseReason = self::normalizeOptionalText(
            $backorderCloseReason,
            255,
            'Backorder close reason',
        );
        $this->status = $status ?? self::deriveStatus($quantityOrdered, $quantityReceived);
    }

    public static function create(
        PurchaseOrderItemIdValueObject $id,
        PurchaseOrderIdValueObject $purchaseOrderId,
        ProductIdValueObject $productId,
        int $quantityOrdered,
        ?PartNumberRevisionIdValueObject $partNumberRevisionId = null,
        ?string $description = null,
        ?string $unitPrice = null,
        ?string $discount = null,
        ?string $taxRate = null,
        ?DateTimeImmutable $expectedAt = null,
        ?string $notes = null,
    ): self {
        return new self(
            id: $id,
            purchaseOrderId: $purchaseOrderId,
            productId: $productId,
            quantityOrdered: $quantityOrdered,
            quantityReceived: 0,
            partNumberRevisionId: $partNumberRevisionId,
            description: $description,
            unitPrice: $unitPrice,
            discount: $discount,
            taxRate: $taxRate,
            expectedAt: $expectedAt,
            status: PurchaseOrderItemStatus::PENDING,
            notes: $notes,
        );
    }

    public function id(): PurchaseOrderItemIdValueObject
    {
        return $this->id;
    }

    public function purchaseOrderId(): PurchaseOrderIdValueObject
    {
        return $this->purchaseOrderId;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function partNumberRevisionId(): ?PartNumberRevisionIdValueObject
    {
        return $this->partNumberRevisionId;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function unitPrice(): ?string
    {
        return $this->unitPrice;
    }

    public function discount(): ?string
    {
        return $this->discount;
    }

    public function taxRate(): ?string
    {
        return $this->taxRate;
    }

    public function expectedAt(): ?DateTimeImmutable
    {
        return $this->expectedAt;
    }

    public function status(): PurchaseOrderItemStatus
    {
        return $this->status;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function backorderExpectedAt(): ?DateTimeImmutable
    {
        return $this->backorderExpectedAt;
    }

    public function backorderClosedAt(): ?DateTimeImmutable
    {
        return $this->backorderClosedAt;
    }

    public function backorderCloseReason(): ?string
    {
        return $this->backorderCloseReason;
    }

    public function quantityOrdered(): int
    {
        return $this->quantityOrdered;
    }

    public function quantityReceived(): int
    {
        return $this->quantityReceived;
    }

    public function quantityPending(): int
    {
        return $this->quantityOrdered - $this->quantityReceived;
    }

    public function isFullyReceived(): bool
    {
        return $this->quantityReceived >= $this->quantityOrdered;
    }

    /**
     * Registra la llegada de una cantidad de unidades para esta línea.
     * Lanza excepción si se intenta recibir más de lo pendiente.
     */
    public function receive(int $quantity): void
    {
        if ($this->status === PurchaseOrderItemStatus::BACKORDER_CLOSED) {
            throw InvalidPurchaseOrderReceiptException::backorderClosed();
        }

        if ($quantity <= 0) {
            throw InvalidPurchaseOrderReceiptException::mustBePositive();
        }

        if ($quantity > $this->quantityPending()) {
            throw new InsufficientStockException(
                sprintf(
                    'Se intenta recibir %d unidades pero solo hay %d pendientes en la orden.',
                    $quantity,
                    $this->quantityPending(),
                ),
            );
        }

        $this->quantityReceived += $quantity;
        $this->status = self::deriveStatus($this->quantityOrdered, $this->quantityReceived);
    }

    public function closeBackorder(string $reason, ?DateTimeImmutable $expectedAt = null): void
    {
        if ($this->isFullyReceived()) {
            throw new InventoryDomainException('A fully received purchase order item cannot be closed as backorder.');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw new InventoryDomainException('Backorder close reason cannot be empty.');
        }

        $this->status = PurchaseOrderItemStatus::BACKORDER_CLOSED;
        $this->backorderCloseReason = self::normalizeOptionalText($reason, 255, 'Backorder close reason');
        $this->backorderExpectedAt = $expectedAt;
        $this->backorderClosedAt = new DateTimeImmutable();
    }

    private static function deriveStatus(int $quantityOrdered, int $quantityReceived): PurchaseOrderItemStatus
    {
        if ($quantityReceived >= $quantityOrdered) {
            return PurchaseOrderItemStatus::RECEIVED;
        }

        if ($quantityReceived > 0) {
            return PurchaseOrderItemStatus::PARTIAL;
        }

        return PurchaseOrderItemStatus::PENDING;
    }

    private static function normalizeAmount(?string $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $normalized)) {
            throw new InventoryDomainException(sprintf('%s must be a non-negative amount with up to two decimals.', $field));
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    private static function normalizeTaxRate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $normalized) || (float) $normalized > 100) {
            throw new InventoryDomainException('Tax rate must be between 0 and 100 with up to two decimals.');
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    private static function normalizeOptionalText(?string $value, int $maxLength, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) > $maxLength) {
            throw new InventoryDomainException(sprintf('%s cannot exceed %d characters.', $field, $maxLength));
        }

        return $normalized;
    }
}
