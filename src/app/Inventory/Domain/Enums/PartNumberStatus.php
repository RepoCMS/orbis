<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartNumberStatus: string
{
    case ACTIVE = 'active';
    case SUPERSEDED = 'superseded';
    case DEPRECATED = 'deprecated';
}
