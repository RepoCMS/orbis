<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\LandedCostType;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class LandedCostTypeEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_landed_cost_type';
    }

    protected function getEnumClass(): string
    {
        return LandedCostType::class;
    }
}
