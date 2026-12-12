<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartInstanceStatus: string
{
    case REGISTERED = 'registered';
    case IN_STOCK = 'in_stock';
    case INSTALLED = 'installed';
    case REMOVED = 'removed';
    case IN_LAB = 'in_lab';
    case REPAIRED = 'repaired';
    case TRANSFORMED = 'transformed';
    case PENDING_TRANSFORMATION = 'pending_transformation';
    case SCRAPPED = 'scrapped';
    case LOST = 'lost';
    case CONSUMED = 'consumed';

    public function isTerminal(): bool
    {
        return in_array($this, [self::TRANSFORMED, self::SCRAPPED, self::LOST, self::CONSUMED], true);
    }

    public function isAvailableForInstallation(): bool
    {
        return in_array($this, [self::REGISTERED, self::IN_STOCK, self::REPAIRED], true);
    }
}
