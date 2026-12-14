<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ProcessSpecialPeriods;

final readonly class ProcessSpecialPeriodsCommand
{
    public function __construct(
        public ?string $today = null,
    ) {
    }
}
