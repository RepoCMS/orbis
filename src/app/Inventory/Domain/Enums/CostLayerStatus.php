<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum CostLayerStatus: string
{
    case OPEN     = 'open';
    case CONSUMED = 'consumed';
    case CLOSED   = 'closed';
}
