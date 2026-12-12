<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum CostAllocationMethod: string
{
    case BY_VALUE    = 'by_value';
    case BY_WEIGHT   = 'by_weight';
    case BY_QUANTITY = 'by_quantity';
}
