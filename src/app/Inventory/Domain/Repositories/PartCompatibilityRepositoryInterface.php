<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartCompatibility;
use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

interface PartCompatibilityRepositoryInterface
{
    public function findById(PartCompatibilityIdValueObject $id): ?PartCompatibility;

    /** @return PartCompatibility[] */
    public function findActiveByProduct(ProductIdValueObject $productId): array;

    public function save(PartCompatibility $compatibility): void;
}
