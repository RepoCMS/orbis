<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\RejectSpecialPermitRequest\RejectSpecialPermitRequestCommand;
use App\Organization\Application\Command\RejectSpecialPermitRequest\RejectSpecialPermitRequestHandler;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Events\SpecialPermitRejected;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use PHPUnit\Framework\TestCase;

final class RejectSpecialPermitRequestHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const REVIEWER_ID = '01BXZ6NDEKTSV4RRFFQ69G5ABD';
    private const REQUEST_ID = '01HZ0000000000000000000003';
    private const VALID_ID = '1710034065';

    private function makeEmployee(string $id): Employee
    {
        return Employee::register(
            id: new EmployeeIdValueObject($id),
            identificationNumber: new EmployeeIdentificationNumberValueObject(self::VALID_ID),
            firstName: 'Juan Carlos',
            lastName: 'Pérez García',
            email: new EmployeeEmailValueObject('juan.perez@example.com'),
            phoneNumber: '0998765432',
            hiredAt: new \DateTimeImmutable('2023-01-01'),
            profile: EmployeeProfile::TECHNICIAN,
        );
    }

    private function makeRequest(?string $requestedBy = null): SpecialPermitRequest
    {
        return SpecialPermitRequest::request(
            id: new SpecialPermitRequestIdValueObject(self::REQUEST_ID),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            type: SpecialPermitType::PERSONAL,
            startDate: new \DateTimeImmutable('2027-03-01'),
            endDate: new \DateTimeImmutable('2027-03-02'),
            reason: 'Trámite personal',
            requestedBy: $requestedBy !== null ? new EmployeeIdValueObject($requestedBy) : null,
        );
    }

    public function testRejectsRequestSuccessfully(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        $request = $this->makeRequest();
        $requestRepo->method('findById')->willReturn($request);
        $employeeRepo->method('findById')->willReturn($this->makeEmployee(self::REVIEWER_ID));

        $requestRepo->expects($this->once())->method('save');
        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(SpecialPermitRejected::class));

        $handler = new RejectSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $transactionManager,
            $publisher,
        );

        ($handler)(new RejectSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::REVIEWER_ID,
            reason: 'Documentación insuficiente',
        ));

        self::assertSame(SpecialPermitRequestStatus::REJECTED, $request->status());
        self::assertSame('Documentación insuficiente', $request->rejectionReason());
    }

    public function testThrowsWhenReasonIsEmpty(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);

        $requestRepo->method('findById')->willReturn($this->makeRequest());
        $employeeRepo->method('findById')->willReturn($this->makeEmployee(self::REVIEWER_ID));

        $handler = new RejectSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('El motivo de rechazo no puede estar vacío.');

        ($handler)(new RejectSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::REVIEWER_ID,
            reason: '   ',
        ));
    }

    public function testThrowsWhenRequesterReviewsOwnRequest(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);

        $requestRepo->method('findById')->willReturn($this->makeRequest(self::EMPLOYEE_ID));
        $employeeRepo->method('findById')->willReturn($this->makeEmployee(self::EMPLOYEE_ID));

        $handler = new RejectSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('El solicitante no puede revisar su propia solicitud.');

        ($handler)(new RejectSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::EMPLOYEE_ID,
            reason: 'Rechazo',
        ));
    }
}
