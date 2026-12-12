<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartLifecycleEventType: string
{
    case REGISTERED = 'registered';
    case INSTALLED = 'installed';
    case REMOVED = 'removed';
    case RETURNED = 'returned';
    case REPAIRED = 'repaired';
    case TRANSFORMED = 'transformed';
    case SCRAPPED = 'scrapped';
    case LOST = 'lost';
    case CONSUMED = 'consumed';
    case LIMIT_REACHED = 'limit_reached';
    case OVERRIDE_GRANTED = 'override_granted';
}
