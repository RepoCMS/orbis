<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\Response;

final readonly class VacationRequestListItemResponse
{
    public function __construct(
        public string $id,
        public string $employeeId,
        public ?string $employeeName,
        public string $startDate,
        public string $endDate,
        public string $status,
        public string $statusLabel,
        public ?string $requestedBy,
        public ?string $requestedByName,
        public ?string $reviewedBy,
        public ?string $reviewedByName,
        public ?string $rejectionReason,
        public string $createdAt,
    ) {
    }
}
