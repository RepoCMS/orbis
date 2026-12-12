<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum BomSource: string
{
    case MANUAL = 'manual';
    case E_PARTNER = 'e_partner';
    case LEGACY = 'legacy';
    case MANUAL_INPUT = 'manual_input';
}
