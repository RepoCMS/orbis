<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;

interface SupplierRepositoryInterface
{
    public function findById(SupplierIdValueObject $id): ?Supplier;

    public function findByCode(string $code): ?Supplier;

    /** @return Supplier[] */
    public function findAll(?bool $active = null): array;

    public function save(Supplier $supplier): void;
}
