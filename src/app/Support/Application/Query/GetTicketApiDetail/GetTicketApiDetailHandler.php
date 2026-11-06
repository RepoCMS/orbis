<?php

declare(strict_types=1);

namespace App\Support\Application\Query\GetTicketApiDetail;

use App\Support\Application\Query\Response\TicketApiResponse;
use App\Support\Domain\Repositories\TicketAssignmentRepositoryInterface;
use App\Support\Domain\Repositories\TicketRepositoryInterface;
use App\Support\Domain\ValueObjects\TicketIdValueObject;

final readonly class GetTicketApiDetailHandler
{
    public function __construct(
        private TicketRepositoryInterface $ticketRepository,
        private TicketAssignmentRepositoryInterface $assignmentRepository,
    ) {
    }

    public function __invoke(GetTicketApiDetailQuery $query): TicketApiResponse
    {
        $ticket = $this->ticketRepository->findById(
            TicketIdValueObject::fromString($query->ticketId),
        );

        if ($ticket === null) {
            throw new \InvalidArgumentException('Ticket no encontrado.');
        }

        if (!$query->hasViewAll && !$this->hasAccess($ticket->id(), $ticket->clientId(), $query)) {
            throw new \InvalidArgumentException('Ticket no encontrado.');
        }

        return TicketApiResponse::fromEntity($ticket, !$query->hasViewAll);
    }

    private function hasAccess(
        TicketIdValueObject $ticketId,
        string $ticketClientId,
        GetTicketApiDetailQuery $query,
    ): bool {
        if ($query->scopeClientId !== null && $query->scopeClientId === $ticketClientId) {
            return true;
        }

        if ($query->scopeEmployeeId === null) {
            return false;
        }

        foreach ($this->assignmentRepository->findActiveByTicket($ticketId) as $assignment) {
            if ($assignment->employeeId() === $query->scopeEmployeeId) {
                return true;
            }
        }

        return false;
    }
}
