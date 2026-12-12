<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartReturn;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

interface PartReturnRepositoryInterface
{
    /** @return PartReturn[] */
    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array;

    public function save(PartReturn $return): void;
}
