<?php

declare(strict_types=1);

namespace App\Organization\Domain\Enums;

enum VacationPeriodStatus: string
{
    case SCHEDULED = 'scheduled';

    case IN_PROGRESS = 'in_progress';

    case COMPLETED = 'completed';

    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::SCHEDULED => 'Programado',
            self::IN_PROGRESS => 'En curso',
            self::COMPLETED => 'Completado',
            self::CANCELLED => 'Cancelado',
        };
    }

    public function isActive(): bool
    {
        return $this === self::SCHEDULED || $this === self::IN_PROGRESS;
    }
}
