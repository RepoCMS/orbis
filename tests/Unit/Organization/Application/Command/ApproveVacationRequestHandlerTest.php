<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\ApproveVacationRequest\ApproveVacationRequestCommand;
use App\Organization\Application\Command\ApproveVacationRequest\ApproveVacationRequestHandler;
use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Entities\VacationRequest;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Enums\VacationRequestStatus;
use App\Organization\Domain\Events\VacationApproved;
use App\Organization\Domain\Events\VacationPeriodStarted;
use App\Organization\Domain\Exceptions\VacationPeriodException;
use App\Organization\Domain\Exceptions\VacationRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use App\Organization\Domain\ValueObjects\VacationRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ApproveVacationRequestHandlerTest extends TestCase
{
    private const REQUEST_ID  = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAW';
    private const REVIEWER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAX';
    private const PERIOD_ID   = '01ARZ3NDEKTSV4RRFFQ69G5FAY';

    private function makeEmployee(string $id, string $email): Employee
    {
        return Employee::register(
            id:                   new EmployeeIdValueObject($id),
            identificationNumber: new EmployeeIdentificationNumberValueObject('1710034065'),
            firstName:            'Empleado Test',
            lastName:             'Apellido Test',
            email:                new EmployeeEmailValueObject($email),
            phoneNumber:          '0998765432',
            hiredAt:              new DateTimeImmutable('2023-01-01'),
            profile:              EmployeeProfile::COORDINATOR,
        );
    }

    private function makeRequest(string $startDate, string $endDate): VacationRequest
    {
        return VacationRequest::request(
            id:         new VacationRequestIdValueObject(self::REQUEST_ID),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            startDate:  new DateTimeImmutable($startDate),
            endDate:    new DateTimeImmutable($endDate),
        );
    }

    public function testApprovesRequestAndCreatesScheduledPeriod(): void
    {
        $request  = $this->makeRequest('2026-12-20', '2026-12-25');
        $reviewer = $this->makeEmployee(self::REVIEWER_ID, 'reviewer@example.com');
        $employee = $this->makeEmployee(self::EMPLOYEE_ID, 'employee@example.com');

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);
        $requestRepo->expects($this->once())->method('save');

        $savedPeriod = null;
        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $periodRepo->method('findOverlapping')->willReturn(null);
        $periodRepo->expects($this->once())->method('save')
            ->willReturnCallback(function (VacationPeriod $period) use (&$savedPeriod): void {
                $savedPeriod = $period;
            });

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findOverlapping')->willReturn(null);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturnCallback(
            fn (EmployeeIdValueObject $id): ?Employee => match ((string) $id) {
                self::REVIEWER_ID => $reviewer,
                self::EMPLOYEE_ID => $employee,
                default           => null,
            },
        );

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::PERIOD_ID);

        $transaction = $this->createMock(TransactionManagerInterface::class);
        $transaction->expects($this->once())->method('begin');
        $transaction->expects($this->once())->method('commit');
        $transaction->expects($this->never())->method('rollback');

        $published = [];
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $publisher->expects($this->once())->method('publish')
            ->willReturnCallback(function (...$events) use (&$published): void {
                $published = $events;
            });

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $idGenerator,
            $transaction,
            $publisher,
        );

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));

        self::assertSame(VacationRequestStatus::APPROVED, $request->status());
        self::assertInstanceOf(VacationPeriod::class, $savedPeriod);
        self::assertSame(VacationPeriodStatus::SCHEDULED, $savedPeriod->status());
        self::assertSame(self::EMPLOYEE_ID, (string) $savedPeriod->employeeId());
        self::assertCount(2, $published);
        self::assertInstanceOf(VacationApproved::class, $published[0]);
        self::assertInstanceOf(VacationPeriodStarted::class, $published[1]);
    }

    public function testStartsEmployeeVacationWhenPeriodAlreadyInProgress(): void
    {
        $request  = $this->makeRequest('2026-12-01', '2026-12-20');
        $reviewer = $this->makeEmployee(self::REVIEWER_ID, 'reviewer@example.com');
        $employee = $this->makeEmployee(self::EMPLOYEE_ID, 'employee@example.com');

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);

        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $periodRepo->method('findOverlapping')->willReturn(null);

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findOverlapping')->willReturn(null);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturnCallback(
            fn (EmployeeIdValueObject $id): ?Employee => match ((string) $id) {
                self::REVIEWER_ID => $reviewer,
                self::EMPLOYEE_ID => $employee,
                default           => null,
            },
        );
        $employeeRepo->expects($this->once())->method('save');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::PERIOD_ID);

        $transaction = $this->createMock(TransactionManagerInterface::class);
        $transaction->expects($this->once())->method('begin');
        $transaction->expects($this->once())->method('commit');

        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $idGenerator,
            $transaction,
            $publisher,
        );

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));

        self::assertSame(EmployeeStatus::ON_VACATION, $employee->status());
    }

    public function testThrowsWhenReviewerNotFound(): void
    {
        $request = $this->makeRequest('2026-12-20', '2026-12-25');

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);
        $requestRepo->expects($this->never())->method('save');

        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturn(null);

        $transaction = $this->createMock(TransactionManagerInterface::class);
        $transaction->expects($this->never())->method('begin');

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transaction,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(EmployeeNotFoundException::class);

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));
    }

    public function testRejectsWhenVacationPeriodOverlaps(): void
    {
        $request  = $this->makeRequest('2026-12-20', '2026-12-25');
        $reviewer = $this->makeEmployee(self::REVIEWER_ID, 'reviewer@example.com');
        $employee = $this->makeEmployee(self::EMPLOYEE_ID, 'employee@example.com');

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);
        $requestRepo->expects($this->never())->method('save');

        $existing = VacationPeriod::schedule(
            id:         new VacationPeriodIdValueObject('01ARZ3NDEKTSV4RRFFQ69G5FB0'),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            startDate:  new DateTimeImmutable('2026-12-22'),
            endDate:    new DateTimeImmutable('2026-12-24'),
        );

        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $periodRepo->method('findOverlapping')->willReturn($existing);
        $periodRepo->expects($this->never())->method('save');

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findOverlapping')->willReturn(null);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturnCallback(
            fn (EmployeeIdValueObject $id): ?Employee => match ((string) $id) {
                self::REVIEWER_ID => $reviewer,
                self::EMPLOYEE_ID => $employee,
                default           => null,
            },
        );

        $transaction = $this->createMock(TransactionManagerInterface::class);
        $transaction->expects($this->never())->method('begin');

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transaction,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(VacationPeriodException::class);

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));
    }

    public function testRejectsWhenStandbyPeriodOverlaps(): void
    {
        $request  = $this->makeRequest('2026-12-20', '2026-12-25');
        $reviewer = $this->makeEmployee(self::REVIEWER_ID, 'reviewer@example.com');
        $employee = $this->makeEmployee(self::EMPLOYEE_ID, 'employee@example.com');

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);

        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $periodRepo->method('findOverlapping')->willReturn(null);

        $standby = StandbyPeriod::schedule(
            id:         new StandbyPeriodIdValueObject('01ARZ3NDEKTSV4RRFFQ69G5FB1'),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            startDate:  new DateTimeImmutable('2026-12-22'),
            endDate:    new DateTimeImmutable('2026-12-24'),
        );

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findOverlapping')->willReturn($standby);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturnCallback(
            fn (EmployeeIdValueObject $id): ?Employee => match ((string) $id) {
                self::REVIEWER_ID => $reviewer,
                self::EMPLOYEE_ID => $employee,
                default           => null,
            },
        );

        $transaction = $this->createMock(TransactionManagerInterface::class);
        $transaction->expects($this->never())->method('begin');

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transaction,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(VacationPeriodException::class);

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));
    }

    public function testRejectsInactiveEmployee(): void
    {
        $request  = $this->makeRequest('2026-12-20', '2026-12-25');
        $reviewer = $this->makeEmployee(self::REVIEWER_ID, 'reviewer@example.com');
        $employee = $this->makeEmployee(self::EMPLOYEE_ID, 'employee@example.com');
        $employee->terminate();

        $requestRepo = $this->createMock(VacationRequestRepositoryInterface::class);
        $requestRepo->method('findById')->willReturn($request);

        $periodRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);

        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturnCallback(
            fn (EmployeeIdValueObject $id): ?Employee => match ((string) $id) {
                self::REVIEWER_ID => $reviewer,
                self::EMPLOYEE_ID => $employee,
                default           => null,
            },
        );

        $handler = new ApproveVacationRequestHandler(
            $requestRepo,
            $periodRepo,
            $standbyRepo,
            $employeeRepo,
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(VacationRequestException::class);

        ($handler)(new ApproveVacationRequestCommand(
            requestId:  self::REQUEST_ID,
            reviewedBy: self::REVIEWER_ID,
        ));
    }
}
