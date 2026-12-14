<?php

declare(strict_types=1);

namespace App\Organization\Domain\Enums;

enum SpecialPermitType: string
{
    case MEDICAL = 'medical';

    case PERSONAL = 'personal';

    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::MEDICAL => 'Médico',
            self::PERSONAL => 'Personal',
            self::OTHER => 'Otro',
        };
    }
}
