<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CreateSpecialPermitRequest;

final readonly class CreateSpecialPermitRequestCommand
{
    public function __construct(
        public string $employeeId,
        public string $type,
        public string $startDate,
        public string $endDate,
        public string $reason,
        public ?string $requestedByEmployeeId = null,
    ) {
    }
}
