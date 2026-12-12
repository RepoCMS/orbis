<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartCompatibilityRelation: string
{
    case INTERCHANGEABLE = 'interchangeable';
    case ALTERNATIVE = 'alternative';
    case SUPERSEDES = 'supersedes';
}
