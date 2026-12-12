<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;

interface LandedCostRepositoryInterface
{
    public function findById(LandedCostIdValueObject $id): ?LandedCost;

    /** @return LandedCost[] */
    public function findByEntry(EntryIdValueObject $entryId): array;

    public function save(LandedCost $landedCost): void;
}
