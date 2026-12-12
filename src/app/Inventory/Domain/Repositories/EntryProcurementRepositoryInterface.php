<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\EntryProcurement;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;

interface EntryProcurementRepositoryInterface
{
    public function findByEntryId(EntryIdValueObject $entryId): ?EntryProcurement;

    public function save(EntryProcurement $procurement): void;
}
