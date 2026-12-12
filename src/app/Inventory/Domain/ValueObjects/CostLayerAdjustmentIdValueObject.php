<?php

declare(strict_types=1);

namespace App\Inventory\Domain\ValueObjects;

use App\Inventory\Domain\Exceptions\CostLayerAdjustmentIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class CostLayerAdjustmentIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new CostLayerAdjustmentIdException('Invalid cost layer adjustment ID.');
    }
}
