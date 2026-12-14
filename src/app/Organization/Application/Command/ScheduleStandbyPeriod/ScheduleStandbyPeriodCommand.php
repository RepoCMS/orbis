<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ScheduleStandbyPeriod;

final readonly class ScheduleStandbyPeriodCommand
{
    public function __construct(
        public string $employeeId,
        public string $startDate,
        public string $endDate,
        public ?string $notes = null,
    ) {
    }
}
