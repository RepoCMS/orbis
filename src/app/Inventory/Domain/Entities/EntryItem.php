<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\EntryItemCondition;
use App\Inventory\Domain\Exceptions\InvalidEntryCostException;
use App\Inventory\Domain\Exceptions\InvalidEntryItemNotesException;
use App\Inventory\Domain\Exceptions\InvalidEntryItemQuantityException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;

final class EntryItem
{
    private const COST_MAX_INTEGER_DIGITS = 10;
    private const NOTES_MAX_LENGTH = 500;

    private ?string $unitCost = null;

    private function __construct(
        private EntryItemIdValueObject $id,
        private EntryIdValueObject $entryId,
        private ProductIdValueObject $productId,
        private LocationIdValueObject $locationId,
        private ?PurchaseOrderItemIdValueObject $purchaseOrderItemId,
        private ?StockSerialNumberValueObject $serialNumber,
        private int $quantity,
        private EntryItemCondition $condition,
        private ?string $notes,
    ) {
    }

    public static function createSerialized(
        EntryItemIdValueObject $id,
        EntryIdValueObject $entryId,
        ProductIdValueObject $productId,
        LocationIdValueObject $locationId,
        StockSerialNumberValueObject $serialNumber,
        ?PurchaseOrderItemIdValueObject $purchaseOrderItemId = null,
        ?string $unitCost = null,
        EntryItemCondition $condition = EntryItemCondition::GOOD,
        ?string $notes = null,
    ): self {
        $item = new self(
            $id,
            $entryId,
            $productId,
            $locationId,
            $purchaseOrderItemId,
            $serialNumber,
            1,
            $condition,
            self::normalizeNotes($notes),
        );
        $item->unitCost = self::normalizeCost($unitCost);

        return $item;
    }

    public static function createNonserialized(
        EntryItemIdValueObject $id,
        EntryIdValueObject $entryId,
        ProductIdValueObject $productId,
        LocationIdValueObject $locationId,
        int $quantity,
        ?PurchaseOrderItemIdValueObject $purchaseOrderItemId = null,
        ?string $unitCost = null,
        EntryItemCondition $condition = EntryItemCondition::GOOD,
        ?string $notes = null,
    ): self {
        if ($quantity <= 0) {
            throw InvalidEntryItemQuantityException::mustBePositive();
        }

        $item = new self(
            $id,
            $entryId,
            $productId,
            $locationId,
            $purchaseOrderItemId,
            null,
            $quantity,
            $condition,
            self::normalizeNotes($notes),
        );
        $item->unitCost = self::normalizeCost($unitCost);

        return $item;
    }

    public function id(): EntryItemIdValueObject
    {
        return $this->id;
    }

    public function entryId(): EntryIdValueObject
    {
        return $this->entryId;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function locationId(): LocationIdValueObject
    {
        return $this->locationId;
    }

    public function purchaseOrderItemId(): ?PurchaseOrderItemIdValueObject
    {
        return $this->purchaseOrderItemId;
    }

    public function serialNumber(): ?StockSerialNumberValueObject
    {
        return $this->serialNumber;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function unitCost(): ?string
    {
        return $this->unitCost;
    }

    public function condition(): EntryItemCondition
    {
        return $this->condition;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function isSerialized(): bool
    {
        return $this->serialNumber !== null;
    }

    private static function normalizeNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }

        $normalized = trim($notes);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) > self::NOTES_MAX_LENGTH) {
            throw InvalidEntryItemNotesException::tooLong(self::NOTES_MAX_LENGTH);
        }

        return $normalized;
    }

    private static function normalizeCost(?string $cost): ?string
    {
        if ($cost === null) {
            return null;
        }

        $normalized = trim($cost);

        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw InvalidEntryCostException::invalidFormat('unitCost');
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        if (strlen($integer) > self::COST_MAX_INTEGER_DIGITS) {
            throw InvalidEntryCostException::tooLarge('unitCost');
        }

        return $integer . '.' . str_pad($decimal, 2, '0');
    }
}
