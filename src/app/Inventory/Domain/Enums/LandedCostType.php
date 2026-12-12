<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum LandedCostType: string
{
    case FREIGHT   = 'freight';
    case INSURANCE = 'insurance';
    case CUSTOMS   = 'customs';
    case BROKER    = 'broker';
    case TRANSPORT = 'transport';
    case OTHER     = 'other';
}
