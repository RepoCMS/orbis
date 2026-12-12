<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\LandedCostStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class LandedCostStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_landed_cost_status';
    }

    protected function getEnumClass(): string
    {
        return LandedCostStatus::class;
    }
}
