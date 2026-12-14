<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class VacationPeriodStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'vacation_period_status';
    }

    protected function getEnumClass(): string
    {
        return VacationPeriodStatus::class;
    }
}
