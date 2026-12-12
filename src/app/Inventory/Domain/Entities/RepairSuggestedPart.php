<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Enums\SuggestedPartRole;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairSuggestedPartIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;

final class RepairSuggestedPart
{
    private function __construct(
        private RepairSuggestedPartIdValueObject $id,
        private RepairTemplateIdValueObject $repairTemplateId,
        private ?string $bomLineId,
        private ProductIdValueObject $productId,
        private SuggestedPartRole $role,
        private int $quantity,
        private ?string $notes,
        private int $order,
    ) {
    }

    public static function register(
        RepairSuggestedPartIdValueObject $id,
        RepairTemplateIdValueObject $repairTemplateId,
        ProductIdValueObject $productId,
        SuggestedPartRole $role,
        int $quantity,
        int $order,
        ?string $bomLineId = null,
        ?string $notes = null,
    ): self {
        if ($quantity <= 0) {
            throw new InventoryDomainException('Suggested part quantity must be greater than zero.');
        }

        if ($order < 0) {
            throw new InventoryDomainException('Suggested part order cannot be negative.');
        }

        $notes = $notes !== null ? trim($notes) : null;

        return new self(
            id: $id,
            repairTemplateId: $repairTemplateId,
            bomLineId: $bomLineId,
            productId: $productId,
            role: $role,
            quantity: $quantity,
            notes: $notes === '' ? null : $notes,
            order: $order,
        );
    }

    public function id(): RepairSuggestedPartIdValueObject
    {
        return $this->id;
    }

    public function repairTemplateId(): RepairTemplateIdValueObject
    {
        return $this->repairTemplateId;
    }

    public function bomLineId(): ?string
    {
        return $this->bomLineId;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function role(): SuggestedPartRole
    {
        return $this->role;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function order(): int
    {
        return $this->order;
    }

    public function update(SuggestedPartRole $role, int $quantity, int $order, ?string $notes = null): void
    {
        if ($quantity <= 0) {
            throw new InventoryDomainException('Suggested part quantity must be greater than zero.');
        }

        if ($order < 0) {
            throw new InventoryDomainException('Suggested part order cannot be negative.');
        }

        $notes = $notes !== null ? trim($notes) : null;

        $this->role = $role;
        $this->quantity = $quantity;
        $this->order = $order;
        $this->notes = $notes === '' ? null : $notes;
    }
}
