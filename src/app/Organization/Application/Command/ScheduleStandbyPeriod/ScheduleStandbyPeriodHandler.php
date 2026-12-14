<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ScheduleStandbyPeriod;

use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Events\StandbyScheduled;
use App\Organization\Domain\Exceptions\StandbyPeriodException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class ScheduleStandbyPeriodHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
        private VacationPeriodRepositoryInterface $vacationPeriodRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(ScheduleStandbyPeriodCommand $command): string
    {
        $employeeId = new EmployeeIdValueObject($command->employeeId);
        $employee = $this->employeeRepository->findById($employeeId);

        if ($employee === null || $employee->isDeleted()) {
            throw EmployeeNotFoundException::withId($command->employeeId);
        }

        if (!$employee->status()->isEmployed()) {
            throw new StandbyPeriodException('No se puede programar un standby para un empleado inactivo.');
        }

        $profile = $employee->profile();
        if (!$profile->isTechnician() && $profile !== EmployeeProfile::COORDINATOR) {
            throw new StandbyPeriodException('Solo los perfiles técnico y coordinador pueden tener standby programado.');
        }

        $startDate = new DateTimeImmutable($command->startDate);
        $endDate = new DateTimeImmutable($command->endDate);

        $period = StandbyPeriod::schedule(
            id: new StandbyPeriodIdValueObject($this->idGenerator->generate()),
            employeeId: $employeeId,
            startDate: $startDate,
            endDate: $endDate,
            notes: $command->notes,
        );

        if ($this->standbyPeriodRepository->findOverlapping($employeeId, $startDate, $endDate) !== null) {
            throw new StandbyPeriodException('El empleado ya tiene un standby que se solapa con las fechas indicadas.');
        }

        if ($this->vacationPeriodRepository->findOverlapping($employeeId, $startDate, $endDate) !== null) {
            throw new StandbyPeriodException('El empleado ya tiene vacaciones que se solapan con las fechas indicadas.');
        }

        $this->transactionManager->begin();

        try {
            $this->standbyPeriodRepository->save($period);

            $this->publisher->publish(new StandbyScheduled(
                periodId: (string) $period->id(),
                employeeId: (string) $period->employeeId(),
                startDate: $period->startDate()->format('Y-m-d'),
                endDate: $period->endDate()->format('Y-m-d'),
                notes: $period->notes(),
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return (string) $period->id();
    }
}
