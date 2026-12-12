<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\CostLayerStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class CostLayerStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_cost_layer_status';
    }

    protected function getEnumClass(): string
    {
        return CostLayerStatus::class;
    }
}
