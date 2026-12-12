<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

interface PartNumberRevisionRepositoryInterface
{
    public function findById(PartNumberRevisionIdValueObject $id): ?PartNumberRevision;

    public function findActiveByProduct(ProductIdValueObject $productId): ?PartNumberRevision;

    /** @return PartNumberRevision[] */
    public function findByProduct(ProductIdValueObject $productId, bool $includeSuperseded = true): array;

    public function existsByProductPartNumberRevision(
        ProductIdValueObject $productId,
        string $partNumber,
        string $revision,
    ): bool;

    public function save(PartNumberRevision $revision): void;
}
