<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\ApproveSpecialPermitRequest\ApproveSpecialPermitRequestCommand;
use App\Organization\Application\Command\ApproveSpecialPermitRequest\ApproveSpecialPermitRequestHandler;
use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Events\SpecialPermitApproved;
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

final class ApproveSpecialPermitRequestHandlerTest extends TestCase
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
            type: SpecialPermitType::MEDICAL,
            startDate: new \DateTimeImmutable('2027-03-01'),
            endDate: new \DateTimeImmutable('2027-03-02'),
            reason: 'Cita médica',
            requestedBy: $requestedBy !== null ? new EmployeeIdValueObject($requestedBy) : null,
        );
    }

    public function testApprovesRequestSuccessfully(): void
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
            ->with($this->isInstanceOf(SpecialPermitApproved::class));

        $handler = new ApproveSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $transactionManager,
            $publisher,
        );

        ($handler)(new ApproveSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::REVIEWER_ID,
        ));

        self::assertSame(SpecialPermitRequestStatus::APPROVED, $request->status());
        self::assertSame(self::REVIEWER_ID, (string) $request->reviewedBy());
    }

    public function testThrowsWhenRequestNotFound(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn(null);

        $handler = new ApproveSpecialPermitRequestHandler(
            $requestRepo,
            $this->createMock(EmployeeRepositoryInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('Solicitud de permiso no encontrada.');

        ($handler)(new ApproveSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::REVIEWER_ID,
        ));
    }

    public function testThrowsWhenReviewerNotFound(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);

        $requestRepo->method('findById')->willReturn($this->makeRequest());
        $employeeRepo->method('findById')->willReturn(null);

        $handler = new ApproveSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(EmployeeNotFoundException::class);

        ($handler)(new ApproveSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::REVIEWER_ID,
        ));
    }

    public function testThrowsWhenRequesterReviewsOwnRequest(): void
    {
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);

        $requestRepo->method('findById')->willReturn($this->makeRequest(self::EMPLOYEE_ID));
        $employeeRepo->method('findById')->willReturn($this->makeEmployee(self::EMPLOYEE_ID));

        $handler = new ApproveSpecialPermitRequestHandler(
            $requestRepo,
            $employeeRepo,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('El solicitante no puede revisar su propia solicitud.');

        ($handler)(new ApproveSpecialPermitRequestCommand(
            requestId: self::REQUEST_ID,
            reviewedByEmployeeId: self::EMPLOYEE_ID,
        ));
    }
}
