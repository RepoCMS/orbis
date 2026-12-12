<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListVacationRequests;

final readonly class ListVacationRequestsQuery
{
    public function __construct(
        public ?string $status = null,
        public ?string $employeeId = null,
        public int $limit = 200,
    ) {
    }
}
