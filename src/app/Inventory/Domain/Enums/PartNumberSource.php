<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PartNumberSource: string
{
    case E_PARTNER = 'e_partner';
    case MANUAL = 'manual';
    case LEGACY = 'legacy';
    case IMPORT = 'import';

    public function canSupersede(PartNumberSource $current): bool
    {
        return match ($this) {
            self::E_PARTNER => true,
            self::MANUAL => $current !== self::E_PARTNER,
            self::LEGACY, self::IMPORT => $current === self::LEGACY,
        };
    }
}
