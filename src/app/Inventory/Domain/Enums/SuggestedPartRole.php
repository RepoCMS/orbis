<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum SuggestedPartRole: string
{
    case REQUIRED = 'required';
    case OPTIONAL = 'optional';
    case CONSUMABLE = 'consumable';
}
