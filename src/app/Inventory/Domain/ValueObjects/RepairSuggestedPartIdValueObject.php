<?php

declare(strict_types=1);

namespace App\Inventory\Domain\ValueObjects;

use App\Inventory\Domain\Exceptions\PartLifecycleIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class RepairSuggestedPartIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new PartLifecycleIdException('Invalid repair suggested part ID.');
    }
}
