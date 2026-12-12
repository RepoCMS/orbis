<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartInstallationSource: string
{
    case TICKET = 'ticket';
    case BASELINE = 'baseline';
    case IMPORT = 'import';
    case MANUAL = 'manual';
}
