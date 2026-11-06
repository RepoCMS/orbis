<?php

declare(strict_types=1);

namespace App\Support\Application\Query\SearchTickets;

final readonly class SearchTicketsQuery
{
    public function __construct(
        public bool $hasViewAll,
        public ?string $scopeClientId = null,
        public ?string $scopeEmployeeId = null,
        public ?string $clientId = null,
        public ?string $employeeId = null,
        public ?string $status = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public int $page = 1,
        public int $limit = 25,
    ) {
    }
}
