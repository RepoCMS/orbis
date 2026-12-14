<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListSpecialPermitRequests;

final readonly class ListSpecialPermitRequestsQuery
{
    public function __construct(
        public string $employeeId,
    ) {
    }
}
