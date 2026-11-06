<?php

declare(strict_types=1);

namespace App\Support\Application\Query\Response;

use App\Support\Domain\Entities\Ticket;

final readonly class TicketListResponse
{
    /**
     * @param TicketApiResponse[] $data
     */
    public function __construct(
        public array $data,
        public int $total,
        public int $page,
        public int $pages,
    ) {
    }

    /**
     * @param Ticket[] $tickets
     */
    public static function fromTickets(
        array $tickets,
        int $total,
        int $page,
        int $limit,
        bool $redactInternal,
    ): self {
        return new self(
            data: array_map(
                static fn (Ticket $ticket) => TicketApiResponse::fromEntity($ticket, $redactInternal),
                $tickets,
            ),
            total: $total,
            page: $page,
            pages: $limit > 0 ? (int) ceil($total / $limit) : 0,
        );
    }
}
