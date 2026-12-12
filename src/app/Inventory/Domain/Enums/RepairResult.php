<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum RepairResult: string
{
    case PENDING = 'pending';
    case REPAIRED = 'repaired';
    case NOT_REPAIRABLE = 'not_repairable';
}
