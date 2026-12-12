<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Inventory\Domain\Enums\LandedCostStatus;
use App\Inventory\Domain\Enums\LandedCostType;
use App\Inventory\Domain\Exceptions\InvalidLandedCostException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use DateTimeImmutable;

final class LandedCost
{
    private function __construct(
        private LandedCostIdValueObject $id,
        private EntryIdValueObject $entryId,
        private LandedCostType $type,
        private string $amount,
        private string $baseAmount,
        private string $currency,
        private string $exchangeRate,
        private CostAllocationMethod $allocationMethod,
        private ?string $documentReference,
        private bool $recoverableTax,
        private LandedCostStatus $status,
        private ?DateTimeImmutable $allocatedAt,
        private ?string $notes,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        LandedCostIdValueObject $id,
        EntryIdValueObject $entryId,
        LandedCostType $type,
        string $amount,
        string $currency,
        string $exchangeRate,
        CostAllocationMethod $allocationMethod,
        ?string $documentReference = null,
        bool $recoverableTax = false,
        ?string $notes = null,
    ): self {
        $normalizedAmount = self::normalizeAmount($amount);
        $normalizedRate   = self::normalizeExchangeRate($exchangeRate);
        $now              = new DateTimeImmutable();

        return new self(
            id: $id,
            entryId: $entryId,
            type: $type,
            amount: $normalizedAmount,
            baseAmount: self::multiply($normalizedAmount, $normalizedRate),
            currency: self::normalizeCurrency($currency),
            exchangeRate: $normalizedRate,
            allocationMethod: $allocationMethod,
            documentReference: self::normalizeOptional($documentReference, 100),
            recoverableTax: $recoverableTax,
            status: LandedCostStatus::DRAFT,
            allocatedAt: null,
            notes: self::normalizeOptional($notes, 500),
            createdAt: $now,
            updatedAt: $now,
        );
    }

    public function id(): LandedCostIdValueObject
    {
        return $this->id;
    }

    public function entryId(): EntryIdValueObject
    {
        return $this->entryId;
    }

    public function type(): LandedCostType
    {
        return $this->type;
    }

    public function amount(): string
    {
        return $this->amount;
    }

    public function baseAmount(): string
    {
        return $this->baseAmount;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function exchangeRate(): string
    {
        return $this->exchangeRate;
    }

    public function allocationMethod(): CostAllocationMethod
    {
        return $this->allocationMethod;
    }

    public function documentReference(): ?string
    {
        return $this->documentReference;
    }

    public function isRecoverableTax(): bool
    {
        return $this->recoverableTax;
    }

    public function status(): LandedCostStatus
    {
        return $this->status;
    }

    public function allocatedAt(): ?DateTimeImmutable
    {
        return $this->allocatedAt;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function isDraft(): bool
    {
        return $this->status === LandedCostStatus::DRAFT;
    }

    public function isAllocated(): bool
    {
        return $this->status === LandedCostStatus::ALLOCATED;
    }

    public function isCancelled(): bool
    {
        return $this->status === LandedCostStatus::CANCELLED;
    }

    public function markAllocated(DateTimeImmutable $allocatedAt): void
    {
        if (!$this->isDraft()) {
            throw InvalidLandedCostException::notDraft();
        }

        $this->status      = LandedCostStatus::ALLOCATED;
        $this->allocatedAt = $allocatedAt;
        $this->updatedAt   = new DateTimeImmutable();
    }

    public function cancel(): void
    {
        if ($this->isCancelled()) {
            throw InvalidLandedCostException::alreadyCancelled();
        }

        if ($this->isAllocated()) {
            throw InvalidLandedCostException::notDraft();
        }

        $this->status    = LandedCostStatus::CANCELLED;
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeAmount(string $amount): string
    {
        $normalized = trim($amount);

        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw InvalidLandedCostException::invalidAmount();
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        $value = $integer . '.' . str_pad($decimal, 2, '0');

        if ((float) $value <= 0.0) {
            throw InvalidLandedCostException::invalidAmount();
        }

        return $value;
    }

    private static function normalizeExchangeRate(string $exchangeRate): string
    {
        $normalized = trim($exchangeRate);

        if (preg_match('/^\d{1,12}(?:\.\d{1,6})?$/', $normalized) !== 1) {
            throw InvalidLandedCostException::invalidExchangeRate();
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        $value = $integer . '.' . str_pad($decimal, 6, '0');

        if ((float) $value <= 0.0) {
            throw InvalidLandedCostException::invalidExchangeRate();
        }

        return $value;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $normalized) !== 1) {
            throw InvalidLandedCostException::invalidCurrency();
        }

        return $normalized;
    }

    private static function normalizeOptional(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) > $maxLength) {
            throw new InvalidLandedCostException('El texto supera la longitud permitida.');
        }

        return $normalized;
    }

    private static function multiply(string $left, string $right): string
    {
        return number_format(round((float) $left * (float) $right, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }
}
