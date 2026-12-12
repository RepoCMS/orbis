<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;

final class RepairPolicy
{
    public const DEFAULT_MAX_REPAIRS = 5;

    private function __construct(
        private RepairPolicyIdValueObject $id,
        private ?ProductIdValueObject $productId,
        private ?string $category,
        private int $maxRepairs,
        private ?int $requiresApprovalAfter,
        private bool $active,
    ) {
    }

    public static function set(
        RepairPolicyIdValueObject $id,
        ?ProductIdValueObject $productId,
        ?string $category,
        int $maxRepairs,
        ?int $requiresApprovalAfter = null,
        bool $active = true,
    ): self {
        $category = $category !== null ? trim($category) : null;

        if (($productId === null) === ($category === null || $category === '')) {
            throw new InventoryDomainException('A repair policy must target exactly one product or category.');
        }

        if ($maxRepairs < 0) {
            throw new InventoryDomainException('Max repairs cannot be negative.');
        }

        if ($requiresApprovalAfter !== null && $requiresApprovalAfter < 0) {
            throw new InventoryDomainException('Approval threshold cannot be negative.');
        }

        return new self(
            id: $id,
            productId: $productId,
            category: $category !== '' ? $category : null,
            maxRepairs: $maxRepairs,
            requiresApprovalAfter: $requiresApprovalAfter ?? $maxRepairs,
            active: $active,
        );
    }

    public function id(): RepairPolicyIdValueObject
    {
        return $this->id;
    }

    public function productId(): ?ProductIdValueObject
    {
        return $this->productId;
    }

    public function category(): ?string
    {
        return $this->category;
    }

    public function maxRepairs(): int
    {
        return $this->maxRepairs;
    }

    public function requiresApprovalAfter(): ?int
    {
        return $this->requiresApprovalAfter;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
