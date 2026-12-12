<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Enums\BomSource;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;

/**
 * Expected part position for an ATM model, module type or generic cabinet.
 * BOM lines are versioned by effective dates; closed lines are never edited.
 */
final class ModelBomLine
{
    private function __construct(
        private ModelBomLineIdValueObject $id,
        private BomScopeType $scopeType,
        private ?string $atmModelId,
        private ?string $modelFamily,
        private ?string $moduleType,
        private ?string $moduleNodeId,
        private ?string $modulePath,
        private ?string $positionCode,
        private ProductIdValueObject $partProductId,
        private ?string $partLabel,
        private int $quantity,
        private bool $optional,
        private bool $consumable,
        private DateTimeImmutable $effectiveFrom,
        private ?DateTimeImmutable $effectiveTo,
        private BomSource $source,
        private ?string $sourceVersion,
        private ?int $sourcePage,
        private bool $active,
    ) {
    }

    public static function register(
        ModelBomLineIdValueObject $id,
        BomScopeType $scopeType,
        ProductIdValueObject $partProductId,
        int $quantity,
        DateTimeImmutable $effectiveFrom,
        BomSource $source,
        ?string $sourceVersion = null,
        ?string $atmModelId = null,
        ?string $modelFamily = null,
        ?string $moduleType = null,
        ?string $moduleNodeId = null,
        ?string $modulePath = null,
        ?string $positionCode = null,
        ?string $partLabel = null,
        bool $optional = false,
        bool $consumable = false,
        ?DateTimeImmutable $effectiveTo = null,
        ?int $sourcePage = null,
        bool $active = true,
    ): self {
        if ($quantity <= 0) {
            throw new InventoryDomainException('BOM quantity must be greater than zero.');
        }

        if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
            throw new InventoryDomainException('BOM effective-to date cannot be before effective-from date.');
        }

        $atmModelId = self::trimOrNull($atmModelId);
        $modelFamily = self::trimOrNull($modelFamily);
        $moduleType = self::trimOrNull($moduleType);
        $moduleNodeId = self::trimOrNull($moduleNodeId);
        $modulePath = self::trimOrNull($modulePath);
        $positionCode = self::trimOrNull($positionCode);
        $sourceVersion = self::trimOrNull($sourceVersion);

        self::assertScope($scopeType, $atmModelId, $modelFamily, $moduleType);

        if ($sourceVersion === null && in_array($source, [BomSource::E_PARTNER, BomSource::MANUAL, BomSource::MANUAL_INPUT], true)) {
            throw new InventoryDomainException('Source version is required for e_partner, manual and manual_input BOM lines.');
        }

        return new self(
            id: $id,
            scopeType: $scopeType,
            atmModelId: $atmModelId,
            modelFamily: $modelFamily,
            moduleType: $moduleType,
            moduleNodeId: $moduleNodeId,
            modulePath: $modulePath,
            positionCode: $positionCode,
            partProductId: $partProductId,
            partLabel: self::trimOrNull($partLabel),
            quantity: $quantity,
            optional: $optional,
            consumable: $consumable,
            effectiveFrom: $effectiveFrom,
            effectiveTo: $effectiveTo,
            source: $source,
            sourceVersion: $sourceVersion,
            sourcePage: $sourcePage,
            active: $active,
        );
    }

    public function id(): ModelBomLineIdValueObject
    {
        return $this->id;
    }

    public function scopeType(): BomScopeType
    {
        return $this->scopeType;
    }

    public function atmModelId(): ?string
    {
        return $this->atmModelId;
    }

    public function modelFamily(): ?string
    {
        return $this->modelFamily;
    }

    public function moduleType(): ?string
    {
        return $this->moduleType;
    }

    public function moduleNodeId(): ?string
    {
        return $this->moduleNodeId;
    }

    public function modulePath(): ?string
    {
        return $this->modulePath;
    }

    public function positionCode(): ?string
    {
        return $this->positionCode;
    }

    public function partProductId(): ProductIdValueObject
    {
        return $this->partProductId;
    }

    public function partLabel(): ?string
    {
        return $this->partLabel;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function optional(): bool
    {
        return $this->optional;
    }

    public function consumable(): bool
    {
        return $this->consumable;
    }

    public function effectiveFrom(): DateTimeImmutable
    {
        return $this->effectiveFrom;
    }

    public function effectiveTo(): ?DateTimeImmutable
    {
        return $this->effectiveTo;
    }

    public function source(): BomSource
    {
        return $this->source;
    }

    public function sourceVersion(): ?string
    {
        return $this->sourceVersion;
    }

    public function sourcePage(): ?int
    {
        return $this->sourcePage;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function isEffectiveAt(DateTimeImmutable $at): bool
    {
        return $this->active
            && $this->effectiveFrom <= $at
            && ($this->effectiveTo === null || $this->effectiveTo >= $at);
    }

    public function close(DateTimeImmutable $effectiveTo): void
    {
        if (!$this->active) {
            throw new InventoryDomainException('BOM line is already closed.');
        }

        if ($effectiveTo < $this->effectiveFrom) {
            throw new InventoryDomainException('BOM effective-to date cannot be before effective-from date.');
        }

        $this->effectiveTo = $effectiveTo;
        $this->active = false;
    }

    private static function assertScope(
        BomScopeType $scopeType,
        ?string $atmModelId,
        ?string $modelFamily,
        ?string $moduleType,
    ): void {
        if ($scopeType === BomScopeType::MODEL && $atmModelId === null) {
            throw new InventoryDomainException('Model-scoped BOM lines require an ATM model ID.');
        }

        if ($scopeType === BomScopeType::MODULE_TYPE && $moduleType === null && $modelFamily === null) {
            throw new InventoryDomainException('Module-type BOM lines require a module type or model family.');
        }
    }

    private static function trimOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
