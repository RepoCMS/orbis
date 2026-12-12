<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\PartCompatibilityRelation;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

final class PartCompatibility
{
    private function __construct(
        private PartCompatibilityIdValueObject $id,
        private ProductIdValueObject $partProductId,
        private ProductIdValueObject $compatibleProductId,
        private PartCompatibilityRelation $relation,
        private ?string $notes,
        private bool $active,
    ) {
    }

    public static function register(
        PartCompatibilityIdValueObject $id,
        ProductIdValueObject $partProductId,
        ProductIdValueObject $compatibleProductId,
        PartCompatibilityRelation $relation,
        ?string $notes = null,
        bool $active = true,
    ): self {
        if ((string) $partProductId === (string) $compatibleProductId) {
            throw new InventoryDomainException('A part cannot be compatible with itself.');
        }

        $notes = $notes !== null ? trim($notes) : null;

        return new self(
            id: $id,
            partProductId: $partProductId,
            compatibleProductId: $compatibleProductId,
            relation: $relation,
            notes: $notes === '' ? null : $notes,
            active: $active,
        );
    }

    public function id(): PartCompatibilityIdValueObject
    {
        return $this->id;
    }

    public function partProductId(): ProductIdValueObject
    {
        return $this->partProductId;
    }

    public function compatibleProductId(): ProductIdValueObject
    {
        return $this->compatibleProductId;
    }

    public function relation(): PartCompatibilityRelation
    {
        return $this->relation;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
