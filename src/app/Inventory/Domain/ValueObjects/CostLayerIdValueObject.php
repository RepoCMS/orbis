<?php

declare(strict_types=1);

namespace App\Inventory\Domain\ValueObjects;

use App\Inventory\Domain\Exceptions\CostLayerIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class CostLayerIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new CostLayerIdException('Invalid cost layer ID.');
    }
}
