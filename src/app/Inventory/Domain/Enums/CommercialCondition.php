<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum CommercialCondition: string
{
    case NEW = 'new';
    case REFURBISHED = 'refurbished';
    case REMANUFACTURED = 'remanufactured';
    case USED = 'used';
}
