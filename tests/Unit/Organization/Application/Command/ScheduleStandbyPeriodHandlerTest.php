<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\ScheduleStandbyPeriod\ScheduleStandbyPeriodCommand;
use App\Organization\Application\Command\ScheduleStandbyPeriod\ScheduleStandbyPeriodHandler;
use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Events\StandbyScheduled;
use App\Organization\Domain\Exceptions\StandbyPeriodException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class ScheduleStandbyPeriodHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const GENERATED_PERIOD_ID = '01DXZ6NDEKTSV4RRFFQ69G5ABC';
    private const VALID_ID = '1710034065';

    private function makeEmployee(EmployeeProfile $profile = EmployeeProfile::TECHNICIAN): Employee
    {
        return Employee::register(
            id: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            identificationNumber: new EmployeeIdentificationNumberValueObject(self::VALID_ID),
            firstName: 'Juan Carlos',
            lastName: 'Pérez García',
            email: new EmployeeEmailValueObject('juan.perez@example.com'),
            phoneNumber: '0998765432',
            hiredAt: new \DateTimeImmutable('2023-01-01'),
            profile: $profile,
        );
    }

    private function makeHandler(
        EmployeeRepositoryInterface $employeeRepo,
        StandbyPeriodRepositoryInterface $standbyRepo,
        VacationPeriodRepositoryInterface $vacationRepo,
        IdGeneratorInterface $idGenerator,
        TransactionManagerInterface $transactionManager,
        DomainEventPublisherInterface $publisher,
    ): ScheduleStandbyPeriodHandler {
        return new ScheduleStandbyPeriodHandler(
            $employeeRepo,
            $standbyRepo,
            $vacationRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );
    }

    public function testSchedulesStandbySuccessfully(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $vacationRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        $employeeRepo->method('findById')->willReturn($this->makeEmployee());
        $idGenerator->method('generate')->willReturn(self::GENERATED_PERIOD_ID);

        $savedPeriod = null;
        $standbyRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (StandbyPeriod $period) use (&$savedPeriod): void {
                $savedPeriod = $period;
            });

        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(StandbyScheduled::class));

        $handler = $this->makeHandler(
            $employeeRepo,
            $standbyRepo,
            $vacationRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );

        $result = ($handler)(new ScheduleStandbyPeriodCommand(
            employeeId: self::EMPLOYEE_ID,
            startDate: '2027-07-01',
            endDate: '2027-07-02',
            notes: 'Standby por mantenimiento de fin de semana',
        ));

        self::assertSame(self::GENERATED_PERIOD_ID, $result);
        self::assertNotNull($savedPeriod);
        self::assertSame(self::EMPLOYEE_ID, (string) $savedPeriod->employeeId());
        self::assertSame(StandbyPeriodStatus::SCHEDULED, $savedPeriod->status());
        self::assertSame('Standby por mantenimiento de fin de semana', $savedPeriod->notes());
    }

    public function testThrowsWhenEmployeeNotFound(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturn(null);

        $handler = $this->makeHandler(
            $employeeRepo,
            $this->createMock(StandbyPeriodRepositoryInterface::class),
            $this->createMock(VacationPeriodRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(EmployeeNotFoundException::class);

        ($handler)(new ScheduleStandbyPeriodCommand(
            employeeId: self::EMPLOYEE_ID,
            startDate: '2027-07-01',
            endDate: '2027-07-02',
        ));
    }

    public function testThrowsWhenProfileDoesNotAllowStandby(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturn($this->makeEmployee(EmployeeProfile::ADMINISTRATIVE));

        $handler = $this->makeHandler(
            $employeeRepo,
            $this->createMock(StandbyPeriodRepositoryInterface::class),
            $this->createMock(VacationPeriodRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(StandbyPeriodException::class);
        $this->expectExceptionMessage('Solo los perfiles técnico y coordinador pueden tener standby programado.');

        ($handler)(new ScheduleStandbyPeriodCommand(
            employeeId: self::EMPLOYEE_ID,
            startDate: '2027-07-01',
            endDate: '2027-07-02',
        ));
    }

    public function testThrowsWhenStandbyOverlaps(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);

        $employeeRepo->method('findById')->willReturn($this->makeEmployee());
        $idGenerator->method('generate')->willReturn(self::GENERATED_PERIOD_ID);

        $standbyRepo->method('findOverlapping')->willReturn(
            StandbyPeriod::schedule(
                id: new StandbyPeriodIdValueObject('01HZ0000000000000000000001'),
                employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
                startDate: new \DateTimeImmutable('2027-07-01'),
                endDate: new \DateTimeImmutable('2027-07-05'),
            ),
        );

        $handler = $this->makeHandler(
            $employeeRepo,
            $standbyRepo,
            $this->createMock(VacationPeriodRepositoryInterface::class),
            $idGenerator,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(StandbyPeriodException::class);
        $this->expectExceptionMessage('El empleado ya tiene un standby que se solapa con las fechas indicadas.');

        ($handler)(new ScheduleStandbyPeriodCommand(
            employeeId: self::EMPLOYEE_ID,
            startDate: '2027-07-01',
            endDate: '2027-07-02',
        ));
    }

    public function testThrowsWhenVacationOverlaps(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $vacationRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);

        $employeeRepo->method('findById')->willReturn($this->makeEmployee());
        $idGenerator->method('generate')->willReturn(self::GENERATED_PERIOD_ID);

        $vacationRepo->method('findOverlapping')->willReturn(
            \App\Organization\Domain\Entities\VacationPeriod::schedule(
                id: new \App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject('01HZ0000000000000000000002'),
                employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
                startDate: new \DateTimeImmutable('2027-07-01'),
                endDate: new \DateTimeImmutable('2027-07-05'),
            ),
        );

        $handler = $this->makeHandler(
            $employeeRepo,
            $this->createMock(StandbyPeriodRepositoryInterface::class),
            $vacationRepo,
            $idGenerator,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(StandbyPeriodException::class);
        $this->expectExceptionMessage('El empleado ya tiene vacaciones que se solapan con las fechas indicadas.');

        ($handler)(new ScheduleStandbyPeriodCommand(
            employeeId: self::EMPLOYEE_ID,
            startDate: '2027-07-01',
            endDate: '2027-07-02',
        ));
    }
}
