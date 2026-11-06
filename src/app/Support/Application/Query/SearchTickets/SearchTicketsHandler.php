<?php

declare(strict_types=1);

namespace App\Support\Application\Query\SearchTickets;

use App\Support\Application\Exception\TicketScopeConflictException;
use App\Support\Application\Exception\ValidationException;
use App\Support\Application\Query\Response\TicketListResponse;
use App\Support\Domain\Criteria\TicketSearchCriteria;
use App\Support\Domain\Enums\TicketStatus;
use App\Support\Domain\Repositories\TicketRepositoryInterface;

final readonly class SearchTicketsHandler
{
    public function __construct(
        private TicketRepositoryInterface $ticketRepository,
    ) {
    }

    public function __invoke(SearchTicketsQuery $query): TicketListResponse
    {
        if ($query->page < 1) {
            throw ValidationException::withErrors(['page' => 'La página debe ser mayor o igual a 1.']);
        }

        if ($query->limit < 1 || $query->limit > 100) {
            throw ValidationException::withErrors(['limit' => 'El límite debe estar entre 1 y 100.']);
        }

        if (!$query->hasViewAll && $query->scopeEmployeeId === null && $query->scopeClientId === null) {
            throw TicketScopeConflictException::noScope();
        }

        $employeeId = $query->employeeId;
        $clientId = $query->clientId;

        if ($query->scopeEmployeeId !== null) {
            if ($employeeId !== null && $employeeId !== $query->scopeEmployeeId) {
                throw TicketScopeConflictException::cannotFilterBy('otro empleado');
            }
            $employeeId = $query->scopeEmployeeId;
        }

        if ($query->scopeClientId !== null) {
            if ($clientId !== null && $clientId !== $query->scopeClientId) {
                throw TicketScopeConflictException::cannotFilterBy('otro cliente');
            }
            $clientId = $query->scopeClientId;
        }

        $criteria = new TicketSearchCriteria(
            clientId: $clientId,
            employeeId: $employeeId,
            statuses: $this->parseStatuses($query->status),
            dateFrom: $this->parseDate($query->dateFrom, 'dateFrom'),
            dateTo: $this->parseDate($query->dateTo, 'dateTo', endOfDay: true),
            page: $query->page,
            limit: $query->limit,
        );

        return TicketListResponse::fromTickets(
            tickets: $this->ticketRepository->search($criteria),
            total: $this->ticketRepository->count($criteria),
            page: $query->page,
            limit: $query->limit,
            redactInternal: !$query->hasViewAll,
        );
    }

    /**
     * @return TicketStatus[]
     */
    private function parseStatuses(?string $status): array
    {
        if ($status === null || trim($status) === '') {
            return [];
        }

        $statuses = [];
        foreach (explode(',', $status) as $value) {
            $value = trim($value);
            if ($value === '') {
                continue;
            }

            $status = TicketStatus::tryFrom($value);
            if ($status === null) {
                throw ValidationException::withErrors(['status' => sprintf('Estado no válido: %s.', $value)]);
            }

            $statuses[] = $status;
        }

        return $statuses;
    }

    private function parseDate(?string $date, string $field, bool $endOfDay = false): ?\DateTimeImmutable
    {
        if ($date === null || trim($date) === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            trim($date),
            new \DateTimeZone('UTC'),
        );

        if ($parsed === false) {
            throw ValidationException::withErrors([$field => 'La fecha debe tener el formato YYYY-MM-DD.']);
        }

        return $endOfDay ? $parsed->setTime(23, 59, 59) : $parsed;
    }
}
