<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class RepairLimitStatusResponse
{
    public function __construct(
        public string $partInstanceId,
        public int $maxRepairs,
        public int $repairCount,
        public ?int $requiresApprovalAfter,
        public bool $requiresApproval,
        public bool $overrideGranted,
        public bool $canRepair,
    ) {
    }
}
