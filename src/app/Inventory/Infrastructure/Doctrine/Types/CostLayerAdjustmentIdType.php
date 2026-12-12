<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\CostLayerAdjustmentIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class CostLayerAdjustmentIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'cost_layer_adjustment_id';
    }

    protected function getValueObjectClass(): string
    {
        return CostLayerAdjustmentIdValueObject::class;
    }
}
