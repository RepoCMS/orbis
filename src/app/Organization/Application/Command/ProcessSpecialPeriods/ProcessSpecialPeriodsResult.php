<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ProcessSpecialPeriods;

final readonly class ProcessSpecialPeriodsResult
{
    public function __construct(
        public int $startedVacations = 0,
        public int $completedVacations = 0,
        public int $startedStandbys = 0,
        public int $completedStandbys = 0,
    ) {
    }

    public function totalStarted(): int
    {
        return $this->startedVacations + $this->startedStandbys;
    }

    public function totalCompleted(): int
    {
        return $this->completedVacations + $this->completedStandbys;
    }
}
