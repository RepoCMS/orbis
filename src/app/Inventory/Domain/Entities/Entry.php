<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\EntryStatus;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Exceptions\EntryWithoutItemsException;
use App\Inventory\Domain\Exceptions\InvalidEntryCostException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use DateTimeImmutable;

final class Entry
{
    private const ORIGIN_REFERENCE_MAX_LENGTH = 255;
    private const LEGACY_ORIGIN_REFERENCE = 'Migración legacy';
    private const COST_MAX_INTEGER_DIGITS = 10;

    private EntrySourceType $sourceType = EntrySourceType::UNKNOWN;
    private ?PurchaseOrderIdValueObject $purchaseOrderId = null;
    private ?string $originReference = null;
    private ?string $totalCost = null;
    private ?DateTimeImmutable $updatedAt = null;

    private function __construct(
        private EntryIdValueObject $id,
        private string $reference,
        private EntryStatus $status,
        private ?string $notes,
        private UserIdValueObject $createdBy,
        private DateTimeImmutable $createdAt,
        private ?DateTimeImmutable $confirmedAt,
    ) {
    }

    public static function create(
        EntryIdValueObject $id,
        string $reference,
        ?string $notes,
        UserIdValueObject $createdBy,
        EntrySourceType $sourceType,
        ?PurchaseOrderIdValueObject $purchaseOrderId = null,
        ?string $originReference = null,
        ?string $totalCost = null,
    ): self {
        $originReference = self::normalizeOriginReference($originReference);

        if ($sourceType->requiresPurchaseOrder() && $purchaseOrderId === null) {
            throw InvalidEntrySourceException::purchaseOrderRequired();
        }

        if (!$sourceType->requiresPurchaseOrder() && $purchaseOrderId !== null) {
            throw InvalidEntrySourceException::purchaseOrderNotAllowed();
        }

        if ($sourceType->requiresOriginReference() && $originReference === null) {
            throw InvalidEntrySourceException::originReferenceRequired($sourceType->value);
        }

        if ($originReference !== null && mb_strlen($originReference) > self::ORIGIN_REFERENCE_MAX_LENGTH) {
            throw InvalidEntrySourceException::originReferenceTooLong(self::ORIGIN_REFERENCE_MAX_LENGTH);
        }

        $entry = new self(
            id:          $id,
            reference:   $reference,
            status:      EntryStatus::DRAFT,
            notes:       $notes,
            createdBy:   $createdBy,
            createdAt:   new DateTimeImmutable(),
            confirmedAt: null,
        );

        $entry->sourceType      = $sourceType;
        $entry->purchaseOrderId = $purchaseOrderId;
        $entry->originReference = $originReference;
        $entry->totalCost       = self::normalizeCost($totalCost, 'totalCost');

        return $entry;
    }

    public static function reconstitute(
        EntryIdValueObject $id,
        string $reference,
        EntryStatus $status,
        ?string $notes,
        UserIdValueObject $createdBy,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $confirmedAt,
        EntrySourceType $sourceType,
        ?PurchaseOrderIdValueObject $purchaseOrderId,
        ?string $originReference,
        ?string $totalCost,
    ): self {
        $entry = new self(
            id:          $id,
            reference:   $reference,
            status:      $status,
            notes:       $notes,
            createdBy:   $createdBy,
            createdAt:   $createdAt,
            confirmedAt: $confirmedAt,
        );

        $entry->sourceType      = $sourceType;
        $entry->purchaseOrderId = $purchaseOrderId;
        $entry->originReference = $originReference;
        $entry->totalCost       = $totalCost;

        return $entry;
    }

    public function id(): EntryIdValueObject
    {
        return $this->id;
    }

    public function reference(): string
    {
        return $this->reference;
    }

    public function status(): EntryStatus
    {
        return $this->status;
    }

    public function sourceType(): EntrySourceType
    {
        return $this->sourceType;
    }

    public function purchaseOrderId(): ?PurchaseOrderIdValueObject
    {
        return $this->purchaseOrderId;
    }

    public function originReference(): ?string
    {
        return $this->originReference;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function totalCost(): ?string
    {
        return $this->totalCost;
    }

    public function createdBy(): UserIdValueObject
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function isDraft(): bool
    {
        return $this->status === EntryStatus::DRAFT;
    }

    public function isConfirmed(): bool
    {
        return $this->status === EntryStatus::CONFIRMED;
    }

    public function isLegacyMigration(): bool
    {
        return $this->sourceType === EntrySourceType::UNKNOWN
            && $this->purchaseOrderId === null
            && $this->originReference === self::LEGACY_ORIGIN_REFERENCE;
    }

    public function confirm(int $itemCount): void
    {
        $this->assertCanConfirm($itemCount);

        $this->status      = EntryStatus::CONFIRMED;
        $this->confirmedAt = new DateTimeImmutable();
    }

    public function assertCanConfirm(int $itemCount): void
    {
        if (!$this->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" ya fue %s y no puede modificarse.', $this->reference, $this->status->value)
            );
        }

        if ($itemCount <= 0) {
            throw EntryWithoutItemsException::cannotConfirm($this->reference);
        }
    }

    public function cancel(): void
    {
        if (!$this->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" ya fue %s y no puede cancelarse.', $this->reference, $this->status->value)
            );
        }

        $this->status = EntryStatus::CANCELLED;
    }

    public function update(string $reference, ?string $notes, ?string $totalCost, ?string $originReference = null): void
    {
        if (!$this->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" ya fue %s y no puede modificarse.', $this->reference, $this->status->value)
            );
        }

        $originReference = self::normalizeOriginReference($originReference);

        if ($originReference !== null && mb_strlen($originReference) > self::ORIGIN_REFERENCE_MAX_LENGTH) {
            throw InvalidEntrySourceException::originReferenceTooLong(self::ORIGIN_REFERENCE_MAX_LENGTH);
        }

        $this->reference = $reference;
        $this->notes     = $notes;

        if ($originReference !== null) {
            $this->originReference = $originReference;
        }

        $this->totalCost = self::normalizeCost($totalCost, 'totalCost');
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeOriginReference(?string $originReference): ?string
    {
        if ($originReference === null) {
            return null;
        }

        $normalized = trim($originReference);

        return $normalized === '' ? null : $normalized;
    }

    private static function normalizeCost(?string $cost, string $field): ?string
    {
        if ($cost === null) {
            return null;
        }

        $normalized = trim($cost);

        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^\d+(?:\.\d{1,2})?$/', $normalized) !== 1) {
            throw InvalidEntryCostException::invalidFormat($field);
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer             = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        if (strlen($integer) > self::COST_MAX_INTEGER_DIGITS) {
            throw InvalidEntryCostException::tooLarge($field);
        }

        return $integer . '.' . str_pad($decimal, 2, '0');
    }
}
