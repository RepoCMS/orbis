<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ApproveSpecialPermitRequest;

final readonly class ApproveSpecialPermitRequestCommand
{
    public function __construct(
        public string $requestId,
        public string $reviewedByEmployeeId,
    ) {
    }
}
