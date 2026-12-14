<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CancelSpecialPeriod;

final readonly class CancelSpecialPeriodCommand
{
    public function __construct(
        public string $periodType,
        public string $periodId,
        public ?string $cancelledByEmployeeId = null,
    ) {
    }
}
