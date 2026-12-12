<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartInstallationStatus: string
{
    case CONFIRMED = 'confirmed';
    case ESTIMATED = 'estimated';
    case UNKNOWN = 'unknown';
}
