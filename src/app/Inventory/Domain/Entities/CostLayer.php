<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\CostLayerSource;
use App\Inventory\Domain\Enums\CostLayerStatus;
use App\Inventory\Domain\Exceptions\InvalidCostLayerException;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;

final class CostLayer
{
    private function __construct(
        private CostLayerIdValueObject $id,
        private ?EntryIdValueObject $entryId,
        private ?EntryItemIdValueObject $entryItemId,
        private ProductIdValueObject $productId,
        private ?PartInstanceIdValueObject $partInstanceId,
        private int $receivedQuantity,
        private int $remainingQuantity,
        private string $unitCost,
        private string $allocatedLandedCost,
        private string $landedUnitCost,
        private string $currency,
        private string $exchangeRate,
        private string $baseUnitCost,
        private DateTimeImmutable $receivedAt,
        private CostLayerStatus $status,
        private CostLayerSource $source,
        private DateTimeImmutable $createdAt,
    ) {
    }

    public static function create(
        CostLayerIdValueObject $id,
        ?EntryIdValueObject $entryId,
        ?EntryItemIdValueObject $entryItemId,
        ProductIdValueObject $productId,
        ?PartInstanceIdValueObject $partInstanceId,
        int $receivedQuantity,
        string $unitCost,
        string $currency,
        string $exchangeRate,
        DateTimeImmutable $receivedAt,
        CostLayerSource $source = CostLayerSource::RECEIPT,
    ): self {
        if ($receivedQuantity <= 0) {
            throw InvalidCostLayerException::invalidQuantity();
        }

        $requiresEntry = $source === CostLayerSource::RECEIPT || $source === CostLayerSource::ADJUSTMENT;

        if ($requiresEntry && ($entryId === null || $entryItemId === null)) {
            throw InvalidCostLayerException::receiptRequiresEntry();
        }

        if (!$requiresEntry && ($entryId !== null || $entryItemId !== null)) {
            throw InvalidCostLayerException::sourceDoesNotAllowEntry();
        }

        $normalizedUnitCost = self::normalizeAmount($unitCost, 'unitCost');
        $normalizedRate     = self::normalizeExchangeRate($exchangeRate);
        $baseUnitCost       = self::multiply($normalizedUnitCost, $normalizedRate);

        return new self(
            id: $id,
            entryId: $entryId,
            entryItemId: $entryItemId,
            productId: $productId,
            partInstanceId: $partInstanceId,
            receivedQuantity: $receivedQuantity,
            remainingQuantity: $receivedQuantity,
            unitCost: $normalizedUnitCost,
            allocatedLandedCost: '0.00',
            landedUnitCost: $baseUnitCost,
            currency: self::normalizeCurrency($currency),
            exchangeRate: $normalizedRate,
            baseUnitCost: $baseUnitCost,
            receivedAt: $receivedAt->setTime(0, 0),
            status: CostLayerStatus::OPEN,
            source: $source,
            createdAt: new DateTimeImmutable(),
        );
    }

    public function id(): CostLayerIdValueObject
    {
        return $this->id;
    }

    public function entryId(): ?EntryIdValueObject
    {
        return $this->entryId;
    }

    public function entryItemId(): ?EntryItemIdValueObject
    {
        return $this->entryItemId;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function partInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->partInstanceId;
    }

    public function receivedQuantity(): int
    {
        return $this->receivedQuantity;
    }

    public function remainingQuantity(): int
    {
        return $this->remainingQuantity;
    }

    public function unitCost(): string
    {
        return $this->unitCost;
    }

    public function allocatedLandedCost(): string
    {
        return $this->allocatedLandedCost;
    }

    public function landedUnitCost(): string
    {
        return $this->landedUnitCost;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function exchangeRate(): string
    {
        return $this->exchangeRate;
    }

    public function baseUnitCost(): string
    {
        return $this->baseUnitCost;
    }

    public function receivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function status(): CostLayerStatus
    {
        return $this->status;
    }

    public function source(): CostLayerSource
    {
        return $this->source;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isOpen(): bool
    {
        return $this->status === CostLayerStatus::OPEN;
    }

    public function hasRemaining(): bool
    {
        return $this->remainingQuantity > 0;
    }

    public function allocateLandedCost(string $amount): void
    {
        if (!$this->isOpen() || !$this->hasRemaining()) {
            throw InvalidCostLayerException::invalidQuantity();
        }

        $normalized = self::normalizeAmount($amount, 'allocatedLandedCost');

        $this->allocatedLandedCost = self::add($this->allocatedLandedCost, $normalized);
        $this->landedUnitCost      = self::calculateLandedUnitCost(
            $this->baseUnitCost,
            $this->receivedQuantity,
            $this->allocatedLandedCost,
        );
    }

    public function consume(int $quantity): void
    {
        if ($quantity <= 0) {
            throw InvalidCostLayerException::invalidQuantity();
        }

        if ($quantity > $this->remainingQuantity) {
            throw InvalidCostLayerException::insufficientRemaining($this->remainingQuantity, $quantity);
        }

        $this->remainingQuantity -= $quantity;

        if ($this->remainingQuantity === 0) {
            $this->status = CostLayerStatus::CONSUMED;
        }
    }

    public function close(): void
    {
        if ($this->status === CostLayerStatus::CONSUMED) {
            return;
        }

        $this->status = CostLayerStatus::CLOSED;
    }

    private static function calculateLandedUnitCost(string $baseUnitCost, int $receivedQuantity, string $allocated): string
    {
        $baseTotal = self::multiply($baseUnitCost, (string) $receivedQuantity);
        $total     = self::add($baseTotal, $allocated);

        return self::divide($total, (string) $receivedQuantity);
    }

    private static function normalizeAmount(string $amount, string $field): string
    {
        $normalized = trim($amount);

        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw InvalidCostLayerException::invalidAmount($field);
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        return $integer . '.' . str_pad($decimal, 2, '0');
    }

    private static function normalizeExchangeRate(string $exchangeRate): string
    {
        $normalized = trim($exchangeRate);

        if (preg_match('/^\d{1,12}(?:\.\d{1,6})?$/', $normalized) !== 1) {
            throw InvalidCostLayerException::invalidExchangeRate();
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        $value = $integer . '.' . str_pad($decimal, 6, '0');

        if ((float) $value <= 0.0) {
            throw InvalidCostLayerException::invalidExchangeRate();
        }

        return $value;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $normalized) !== 1) {
            throw InvalidCostLayerException::invalidCurrency();
        }

        return $normalized;
    }

    private static function multiply(string $left, string $right): string
    {
        return number_format(round((float) $left * (float) $right, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }

    private static function add(string $left, string $right): string
    {
        return number_format(round((float) $left + (float) $right, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }

    private static function divide(string $amount, string $divisor): string
    {
        return number_format(round((float) $amount / (float) $divisor, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }
}
