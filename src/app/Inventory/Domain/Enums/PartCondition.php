<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartCondition: string
{
    case NEW = 'new';
    case REPAIRED = 'repaired';
    case TRANSFORMED = 'transformed';
    case REFURBISHED = 'refurbished';
    case SCRAPPED = 'scrapped';
}
