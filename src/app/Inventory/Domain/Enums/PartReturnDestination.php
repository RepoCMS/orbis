<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartReturnDestination: string
{
    case STOCK = 'stock';
    case LAB = 'lab';
    case TRANSFORMATION = 'transformation';
    case SCRAP = 'scrap';

    public function requiresLocation(): bool
    {
        return in_array($this, [self::STOCK, self::LAB], true);
    }
}
