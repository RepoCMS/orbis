<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\OverrideRepairLimit;

final readonly class OverrideRepairLimitCommand
{
    public function __construct(
        public string $partInstanceId,
        public string $reason,
        public string $actorId,
    ) {
    }
}
