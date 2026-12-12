<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class LandedCostIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'landed_cost_id';
    }

    protected function getValueObjectClass(): string
    {
        return LandedCostIdValueObject::class;
    }
}
