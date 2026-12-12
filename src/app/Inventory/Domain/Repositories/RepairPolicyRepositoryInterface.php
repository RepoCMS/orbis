<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\RepairPolicy;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;

interface RepairPolicyRepositoryInterface
{
    public function findById(RepairPolicyIdValueObject $id): ?RepairPolicy;

    public function findActiveForProductOrCategory(
        ?ProductIdValueObject $productId,
        ?string $category,
    ): ?RepairPolicy;

    /** @return RepairPolicy[] */
    public function findActive(): array;

    public function save(RepairPolicy $policy): void;
}
