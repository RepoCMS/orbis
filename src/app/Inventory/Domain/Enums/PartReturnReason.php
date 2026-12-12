<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartReturnReason: string
{
    case FAILURE = 'failure';
    case UPGRADE = 'upgrade';
    case DAMAGE = 'damage';
    case END_OF_LIFE = 'end_of_life';
    case OTHER = 'other';
}
