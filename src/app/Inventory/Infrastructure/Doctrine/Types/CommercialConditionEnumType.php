<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\CommercialCondition;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class CommercialConditionEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_commercial_condition';
    }

    protected function getEnumClass(): string
    {
        return CommercialCondition::class;
    }
}
