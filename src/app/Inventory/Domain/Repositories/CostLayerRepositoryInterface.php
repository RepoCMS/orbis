<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

interface CostLayerRepositoryInterface
{
    public function findById(CostLayerIdValueObject $id): ?CostLayer;

    /** @return CostLayer[] */
    public function findByEntry(EntryIdValueObject $entryId): array;

    /** @return CostLayer[] */
    public function findOpenByProductForFifo(ProductIdValueObject $productId): array;

    public function save(CostLayer $costLayer): void;
}
