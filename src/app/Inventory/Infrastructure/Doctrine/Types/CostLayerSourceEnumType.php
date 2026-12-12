<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\CostLayerSource;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class CostLayerSourceEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_cost_layer_source';
    }

    protected function getEnumClass(): string
    {
        return CostLayerSource::class;
    }
}
