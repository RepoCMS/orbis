<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum LandedCostStatus: string
{
    case DRAFT     = 'draft';
    case ALLOCATED = 'allocated';
    case CANCELLED = 'cancelled';
}
