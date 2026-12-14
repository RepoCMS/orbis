<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ProcessSpecialPeriods;

use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Events\StandbyCompleted;
use App\Organization\Domain\Events\VacationPeriodCompleted;
use App\Organization\Domain\Events\VacationPeriodStarted;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use DateTimeImmutable;
use Throwable;

final readonly class ProcessSpecialPeriodsHandler
{
    public function __construct(
        private VacationPeriodRepositoryInterface $vacationPeriodRepository,
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(ProcessSpecialPeriodsCommand $command): ProcessSpecialPeriodsResult
    {
        $today  = $this->resolveToday($command);
        $events = [];

        $startedVacations   = 0;
        $completedVacations = 0;
        $startedStandbys    = 0;
        $completedStandbys  = 0;

        $this->transactionManager->begin();

        try {
            foreach ($this->vacationPeriodRepository->findDueToStart($today) as $period) {
                if ($period->status() !== VacationPeriodStatus::SCHEDULED) {
                    continue;
                }

                $period->begin();
                $this->vacationPeriodRepository->save($period);
                $this->startEmployeeVacation($period->employeeId());

                $events[] = new VacationPeriodStarted(
                    periodId:   (string) $period->id(),
                    employeeId: (string) $period->employeeId(),
                    startDate:  $period->startDate()->format('Y-m-d'),
                    endDate:    $period->endDate()->format('Y-m-d'),
                    status:     $period->status()->value,
                );

                $startedVacations++;
            }

            foreach ($this->standbyPeriodRepository->findDueToStart($today) as $period) {
                if ($period->status() !== StandbyPeriodStatus::SCHEDULED) {
                    continue;
                }

                $period->begin();
                $this->standbyPeriodRepository->save($period);

                $startedStandbys++;
            }

            foreach ($this->vacationPeriodRepository->findDueToEnd($today) as $period) {
                if ($period->status() !== VacationPeriodStatus::IN_PROGRESS) {
                    continue;
                }

                $period->complete();
                $this->vacationPeriodRepository->save($period);
                $this->returnEmployeeFromVacation($period, $today);

                $events[] = new VacationPeriodCompleted(
                    periodId:   (string) $period->id(),
                    employeeId: (string) $period->employeeId(),
                    startDate:  $period->startDate()->format('Y-m-d'),
                    endDate:    $period->endDate()->format('Y-m-d'),
                    status:     $period->status()->value,
                );

                $completedVacations++;
            }

            foreach ($this->standbyPeriodRepository->findDueToEnd($today) as $period) {
                if ($period->status() !== StandbyPeriodStatus::IN_PROGRESS) {
                    continue;
                }

                $period->complete();
                $this->standbyPeriodRepository->save($period);

                $events[] = $this->standbyCompletedEvent($period);

                $completedStandbys++;
            }

            $this->transactionManager->commit();
        } catch (Throwable $e) {
            $this->transactionManager->rollback();

            throw $e;
        }

        if ($events !== []) {
            $this->publisher->publish(...$events);
        }

        return new ProcessSpecialPeriodsResult(
            startedVacations:   $startedVacations,
            completedVacations: $completedVacations,
            startedStandbys:    $startedStandbys,
            completedStandbys:  $completedStandbys,
        );
    }

    private function resolveToday(ProcessSpecialPeriodsCommand $command): DateTimeImmutable
    {
        if ($command->today === null || trim($command->today) === '') {
            return new DateTimeImmutable('today');
        }

        return (new DateTimeImmutable($command->today))->setTime(0, 0, 0);
    }

    private function startEmployeeVacation(EmployeeIdValueObject $employeeId): void
    {
        $employee = $this->employeeRepository->findById($employeeId);

        if ($employee === null || $employee->isDeleted()) {
            return;
        }

        if ($employee->status() !== EmployeeStatus::ACTIVE) {
            return;
        }

        $employee->startVacation();
        $this->employeeRepository->save($employee);
    }

    private function returnEmployeeFromVacation(
        VacationPeriod $period,
        DateTimeImmutable $today,
    ): void {
        $employee = $this->employeeRepository->findById($period->employeeId());

        if ($employee === null || $employee->status() !== EmployeeStatus::ON_VACATION) {
            return;
        }

        $anotherActive = $this->vacationPeriodRepository->findActiveByEmployeeId(
            $period->employeeId(),
            $today,
        );

        if ($anotherActive !== null) {
            return;
        }

        $employee->returnFromVacation();
        $this->employeeRepository->save($employee);
    }

    private function standbyCompletedEvent(StandbyPeriod $period): DomainEvent
    {
        return new StandbyCompleted(
            periodId:   (string) $period->id(),
            employeeId: (string) $period->employeeId(),
            startDate:  $period->startDate()->format('Y-m-d'),
            endDate:    $period->endDate()->format('Y-m-d'),
            status:     $period->status()->value,
        );
    }
}
