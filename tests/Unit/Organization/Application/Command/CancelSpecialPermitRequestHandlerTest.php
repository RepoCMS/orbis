<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\CancelSpecialPermitRequest\CancelSpecialPermitRequestCommand;
use App\Organization\Application\Command\CancelSpecialPermitRequest\CancelSpecialPermitRequestHandler;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Events\SpecialPermitCancelled;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use PHPUnit\Framework\TestCase;

final class CancelSpecialPermitRequestHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const REVIEWER_ID = '01BXZ6NDEKTSV4RRFFQ69G5ABD';
    private const REQUEST_ID = '01HZ0000000000000000000003';

    private function makeRequest(): SpecialPermitRequest
    {
        return SpecialPermitRequest::request(
            id: new SpecialPermitRequestIdValueObject(self::REQUEST_ID),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            type: SpecialPermitType::MEDICAL,
            startDate: new \DateTimeImmutable('2027-03-01'),
            endDate: new \DateTimeImmutable('2027-03-02'),
            reason: 'Cita médica',
        );
    }

    public function testCancelsRequestSuccessfully(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        $request = $this->makeRequest();
        $requestRepo->method('findById')->willReturn($request);

        $requestRepo->expects($this->once())->method('save');
        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(SpecialPermitCancelled::class));

        $handler = new CancelSpecialPermitRequestHandler(
            $requestRepo,
            $transactionManager,
            $publisher,
        );

        ($handler)(new CancelSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
        ));

        self::assertSame(SpecialPermitRequestStatus::CANCELLED, $request->status());
    }

    public function testThrowsWhenRequestNotFound(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn(null);

        $handler = new CancelSpecialPermitRequestHandler(
            $requestRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('Solicitud de permiso no encontrada.');

        ($handler)(new CancelSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
        ));
    }

    public function testThrowsWhenRequestIsNotPending(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);

        $request = $this->makeRequest();
        $request->approve(new EmployeeIdValueObject(self::REVIEWER_ID));
        $requestRepo->method('findById')->willReturn($request);

        $handler = new CancelSpecialPermitRequestHandler(
            $requestRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('Solo se puede cancelar una solicitud pendiente.');

        ($handler)(new CancelSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
        ));
    }
}
