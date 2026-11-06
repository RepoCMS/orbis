<?php

declare(strict_types=1);

namespace App\Support\Domain\Criteria;

use App\Support\Domain\Enums\TicketStatus;

final readonly class TicketSearchCriteria
{
    /**
     * @param TicketStatus[] $statuses
     */
    public function __construct(
        public ?string $clientId = null,
        public ?string $employeeId = null,
        public array $statuses = [],
        public ?\DateTimeImmutable $dateFrom = null,
        public ?\DateTimeImmutable $dateTo = null,
        public int $page = 1,
        public int $limit = 25,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
