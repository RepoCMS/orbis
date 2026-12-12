<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum EntryItemCondition: string
{
    case GOOD       = 'good';
    case DAMAGED    = 'damaged';
    case INCOMPLETE = 'incomplete';
}
