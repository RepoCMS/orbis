<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Enums\PartNumberStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;

/**
 * Immutable part number revision. Published revisions are never edited:
 * a change creates a new revision and supersedes the previous one.
 */
final class PartNumberRevision
{
    private function __construct(
        private PartNumberRevisionIdValueObject $id,
        private ProductIdValueObject $productId,
        private string $partNumber,
        private string $revision,
        private PartNumberSource $source,
        private ?string $sourceVersion,
        private DateTimeImmutable $effectiveFrom,
        private ?DateTimeImmutable $effectiveTo,
        private ?PartNumberRevisionIdValueObject $supersedesId,
        private PartNumberStatus $status,
        private ?string $notes,
        private DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(
        PartNumberRevisionIdValueObject $id,
        ProductIdValueObject $productId,
        string $partNumber,
        string $revision,
        PartNumberSource $source,
        ?string $sourceVersion,
        DateTimeImmutable $effectiveFrom,
        ?DateTimeImmutable $effectiveTo = null,
        ?PartNumberRevisionIdValueObject $supersedesId = null,
        ?string $notes = null,
        PartNumberStatus $status = PartNumberStatus::ACTIVE,
    ): self {
        $partNumber = trim($partNumber);
        $revision   = trim($revision);
        $sourceVersion = $sourceVersion !== null ? trim($sourceVersion) : null;

        if ($partNumber === '') {
            throw new InventoryDomainException('Part number cannot be empty.');
        }

        if ($revision === '') {
            throw new InventoryDomainException('Part number revision cannot be empty.');
        }

        if ($sourceVersion === '' || ($sourceVersion === null && in_array($source, [PartNumberSource::E_PARTNER, PartNumberSource::MANUAL], true))) {
            throw new InventoryDomainException('Source version is required for e_partner and manual revisions.');
        }

        if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
            throw new InventoryDomainException('Effective-to date cannot be before effective-from date.');
        }

        return new self(
            id: $id,
            productId: $productId,
            partNumber: $partNumber,
            revision: $revision,
            source: $source,
            sourceVersion: $sourceVersion,
            effectiveFrom: $effectiveFrom,
            effectiveTo: $effectiveTo,
            supersedesId: $supersedesId,
            status: $status,
            notes: $notes,
            createdAt: new DateTimeImmutable(),
        );
    }

    public function id(): PartNumberRevisionIdValueObject
    {
        return $this->id;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function partNumber(): string
    {
        return $this->partNumber;
    }

    public function revision(): string
    {
        return $this->revision;
    }

    public function source(): PartNumberSource
    {
        return $this->source;
    }

    public function sourceVersion(): ?string
    {
        return $this->sourceVersion;
    }

    public function effectiveFrom(): DateTimeImmutable
    {
        return $this->effectiveFrom;
    }

    public function effectiveTo(): ?DateTimeImmutable
    {
        return $this->effectiveTo;
    }

    public function supersedesId(): ?PartNumberRevisionIdValueObject
    {
        return $this->supersedesId;
    }

    public function status(): PartNumberStatus
    {
        return $this->status;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isActive(): bool
    {
        return $this->status === PartNumberStatus::ACTIVE;
    }

    public function isEffectiveAt(DateTimeImmutable $at): bool
    {
        return $this->effectiveFrom <= $at && ($this->effectiveTo === null || $this->effectiveTo >= $at);
    }

    public function assertCanBeSupersededBy(PartNumberSource $source): void
    {
        if (!$this->isActive()) {
            throw new InventoryDomainException('Only an active revision can be superseded.');
        }

        if (!$source->canSupersede($this->source)) {
            throw new InventoryDomainException(
                sprintf('Source "%s" cannot supersede an active "%s" revision.', $source->value, $this->source->value),
            );
        }
    }

    public function supersede(DateTimeImmutable $effectiveTo): void
    {
        if (!$this->isActive()) {
            throw new InventoryDomainException('Only an active revision can be superseded.');
        }

        if ($effectiveTo < $this->effectiveFrom) {
            throw new InventoryDomainException('Effective-to date cannot be before effective-from date.');
        }

        $this->status      = PartNumberStatus::SUPERSEDED;
        $this->effectiveTo = $effectiveTo;
    }

    public function deprecate(DateTimeImmutable $effectiveTo): void
    {
        if ($this->status === PartNumberStatus::DEPRECATED) {
            return;
        }

        $this->status      = PartNumberStatus::DEPRECATED;
        $this->effectiveTo = $effectiveTo;
    }
}
