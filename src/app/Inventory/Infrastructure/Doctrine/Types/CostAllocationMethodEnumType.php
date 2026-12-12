<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class CostAllocationMethodEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_cost_allocation_method';
    }

    protected function getEnumClass(): string
    {
        return CostAllocationMethod::class;
    }
}
