<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartCondition;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartConditionEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_condition';
    }

    protected function getEnumClass(): string
    {
        return PartCondition::class;
    }
}
