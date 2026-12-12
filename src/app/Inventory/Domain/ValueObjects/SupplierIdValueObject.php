<?php

declare(strict_types=1);

namespace App\Inventory\Domain\ValueObjects;

use App\Inventory\Domain\Exceptions\SupplierIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class SupplierIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new SupplierIdException('Invalid supplier ID.');
    }
}
