<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class StandbyPeriodStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'standby_period_status';
    }

    protected function getEnumClass(): string
    {
        return StandbyPeriodStatus::class;
    }
}
