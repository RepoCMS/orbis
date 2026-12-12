<?php

declare(strict_types=1);

namespace App\Inventory\Domain\ValueObjects;

use App\Inventory\Domain\Exceptions\LandedCostIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class LandedCostIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new LandedCostIdException('Invalid landed cost ID.');
    }
}
