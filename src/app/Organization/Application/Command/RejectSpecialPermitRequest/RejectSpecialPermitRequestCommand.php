<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\RejectSpecialPermitRequest;

final readonly class RejectSpecialPermitRequestCommand
{
    public function __construct(
        public string $requestId,
        public string $reviewedByEmployeeId,
        public string $reason,
    ) {
    }
}
