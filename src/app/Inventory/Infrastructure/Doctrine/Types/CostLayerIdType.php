<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class CostLayerIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'cost_layer_id';
    }

    protected function getValueObjectClass(): string
    {
        return CostLayerIdValueObject::class;
    }
}
