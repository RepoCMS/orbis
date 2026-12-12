<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum BomScopeType: string
{
    case MODEL = 'model';
    case MODULE_TYPE = 'module_type';
    case GENERIC = 'generic';

    public function priority(): int
    {
        return match ($this) {
            self::MODEL => 3,
            self::MODULE_TYPE => 2,
            self::GENERIC => 1,
        };
    }
}
