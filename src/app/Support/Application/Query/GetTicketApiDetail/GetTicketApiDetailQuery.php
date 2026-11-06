<?php

declare(strict_types=1);

namespace App\Support\Application\Query\GetTicketApiDetail;

final readonly class GetTicketApiDetailQuery
{
    public function __construct(
        public string $ticketId,
        public string $requesterId,
        public bool $hasViewAll,
        public ?string $scopeClientId = null,
        public ?string $scopeEmployeeId = null,
    ) {
    }
}
