<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CompleteSpecialPeriod;

final readonly class CompleteSpecialPeriodCommand
{
    public function __construct(
        public string $periodType,
        public string $periodId,
        public ?string $completedByEmployeeId = null,
    ) {
    }
}
