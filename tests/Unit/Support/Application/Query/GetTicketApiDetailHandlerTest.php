<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Application\Query;

use App\Support\Application\Query\GetTicketApiDetail\GetTicketApiDetailHandler;
use App\Support\Application\Query\GetTicketApiDetail\GetTicketApiDetailQuery;
use App\Support\Domain\Entities\Ticket;
use App\Support\Domain\Entities\TicketAssignment;
use App\Support\Domain\Enums\ServiceType;
use App\Support\Domain\Repositories\TicketAssignmentRepositoryInterface;
use App\Support\Domain\Repositories\TicketRepositoryInterface;
use App\Support\Domain\ValueObjects\TicketAssignmentIdValueObject;
use App\Support\Domain\ValueObjects\TicketIdValueObject;
use PHPUnit\Framework\TestCase;

final class GetTicketApiDetailHandlerTest extends TestCase
{
    private const TICKET_ID   = '01HZ0000000000000000000001';
    private const CLIENT_ID   = '01HZ0000000000000000000002';
    private const TERMINAL_ID = '01HZ0000000000000000000003';
    private const CREATED_BY  = '01HZ0000000000000000000004';
    private const EMPLOYEE_ID = '01HZ0000000000000000000005';
    private const OTHER_ID    = '01HZ0000000000000000000006';

    public function testReturnsDetailForViewAll(): void
    {
        $ticket = $this->createTicket();

        $ticketRepo = $this->createMock(TicketRepositoryInterface::class);
        $ticketRepo->method('findById')->willReturn($ticket);

        $assignmentRepo = $this->createMock(TicketAssignmentRepositoryInterface::class);
        $assignmentRepo->expects(self::never())->method('findActiveByTicket');

        $handler = new GetTicketApiDetailHandler($ticketRepo, $assignmentRepo);
        $result = ($handler)(new GetTicketApiDetailQuery(
            ticketId: self::TICKET_ID,
            requesterId: self::CREATED_BY,
            hasViewAll: true,
        ));

        self::assertSame(self::TICKET_ID, $result->id);
        self::assertSame(self::CLIENT_ID, $result->clientId);
    }

    public function testAllowsAssignedEmployee(): void
    {
        $ticketRepo = $this->createMock(TicketRepositoryInterface::class);
        $ticketRepo->method('findById')->willReturn($this->createTicket());

        $assignmentRepo = $this->createMock(TicketAssignmentRepositoryInterface::class);
        $assignmentRepo->method('findActiveByTicket')->willReturn([$this->createAssignment()]);

        $handler = new GetTicketApiDetailHandler($ticketRepo, $assignmentRepo);
        $result = ($handler)(new GetTicketApiDetailQuery(
            ticketId: self::TICKET_ID,
            requesterId: self::CREATED_BY,
            hasViewAll: false,
            scopeEmployeeId: self::EMPLOYEE_ID,
        ));

        self::assertSame(self::TICKET_ID, $result->id);
    }

    public function testAllowsClientContact(): void
    {
        $ticketRepo = $this->createMock(TicketRepositoryInterface::class);
        $ticketRepo->method('findById')->willReturn($this->createTicket());

        $assignmentRepo = $this->createMock(TicketAssignmentRepositoryInterface::class);
        $assignmentRepo->expects(self::never())->method('findActiveByTicket');

        $handler = new GetTicketApiDetailHandler($ticketRepo, $assignmentRepo);
        $result = ($handler)(new GetTicketApiDetailQuery(
            ticketId: self::TICKET_ID,
            requesterId: self::CREATED_BY,
            hasViewAll: false,
            scopeClientId: self::CLIENT_ID,
        ));

        self::assertSame(self::CLIENT_ID, $result->clientId);
    }

    public function testDeniesOutOfScope(): void
    {
        $ticketRepo = $this->createMock(TicketRepositoryInterface::class);
        $ticketRepo->method('findById')->willReturn($this->createTicket());

        $assignmentRepo = $this->createMock(TicketAssignmentRepositoryInterface::class);
        $assignmentRepo->method('findActiveByTicket')->willReturn([$this->createAssignment()]);

        $handler = new GetTicketApiDetailHandler($ticketRepo, $assignmentRepo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no encontrado');

        ($handler)(new GetTicketApiDetailQuery(
            ticketId: self::TICKET_ID,
            requesterId: self::CREATED_BY,
            hasViewAll: false,
            scopeEmployeeId: self::OTHER_ID,
        ));
    }

    public function testThrowsWhenTicketNotFound(): void
    {
        $ticketRepo = $this->createMock(TicketRepositoryInterface::class);
        $ticketRepo->method('findById')->willReturn(null);

        $assignmentRepo = $this->createMock(TicketAssignmentRepositoryInterface::class);

        $handler = new GetTicketApiDetailHandler($ticketRepo, $assignmentRepo);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('no encontrado');

        ($handler)(new GetTicketApiDetailQuery(
            ticketId: self::TICKET_ID,
            requesterId: self::CREATED_BY,
            hasViewAll: true,
        ));
    }

    private function createTicket(): Ticket
    {
        return Ticket::create(
            id: TicketIdValueObject::fromString(self::TICKET_ID),
            ticketNumber: 'TK-2026-000001',
            clientId: self::CLIENT_ID,
            terminalAssignmentId: self::TERMINAL_ID,
            serviceType: ServiceType::CORRECTIVO,
            description: 'ATM fuera de servicio',
            createdBy: self::CREATED_BY,
        );
    }

    private function createAssignment(): TicketAssignment
    {
        return TicketAssignment::create(
            id: new TicketAssignmentIdValueObject('01HZ0000000000000000000007'),
            ticketId: TicketIdValueObject::fromString(self::TICKET_ID),
            employeeId: self::EMPLOYEE_ID,
            isInCharge: true,
        );
    }
}
