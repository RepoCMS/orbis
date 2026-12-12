<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum CostLayerSource: string
{
    case RECEIPT    = 'receipt';
    case OPENING    = 'opening';
    case ADJUSTMENT = 'adjustment';
    case MANUAL     = 'manual';
}
