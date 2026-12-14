<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CancelSpecialPeriod;

use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Events\StandbyCancelled;
use App\Organization\Domain\Events\VacationPeriodCancelled;
use App\Organization\Domain\Exceptions\StandbyPeriodException;
use App\Organization\Domain\Exceptions\VacationPeriodException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

final readonly class CancelSpecialPeriodHandler
{
    public function __construct(
        private VacationPeriodRepositoryInterface $vacationPeriodRepository,
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(CancelSpecialPeriodCommand $command): void
    {
        $type = strtolower(trim($command->periodType));

        $this->transactionManager->begin();

        try {
            $events = match ($type) {
                'vacation' => $this->cancelVacation($command),
                'standby'  => $this->cancelStandby($command),
                default    => throw new InvalidArgumentException('Tipo de período inválido.'),
            };

            $this->transactionManager->commit();
        } catch (Throwable $e) {
            $this->transactionManager->rollback();

            throw $e;
        }

        if ($events !== []) {
            $this->publisher->publish(...$events);
        }
    }

    /** @return DomainEvent[] */
    private function cancelVacation(CancelSpecialPeriodCommand $command): array
    {
        $period = $this->vacationPeriodRepository->findById(
            new VacationPeriodIdValueObject($command->periodId),
        ) ?? throw new VacationPeriodException('Periodo de vacaciones no encontrado.');

        $wasInProgress = $period->status() === VacationPeriodStatus::IN_PROGRESS;

        $period->cancel();
        $this->vacationPeriodRepository->save($period);

        if ($wasInProgress) {
            $this->returnEmployeeFromVacation($period);
        }

        return [
            new VacationPeriodCancelled(
                periodId:   (string) $period->id(),
                employeeId: (string) $period->employeeId(),
                startDate:  $period->startDate()->format('Y-m-d'),
                endDate:    $period->endDate()->format('Y-m-d'),
                status:     $period->status()->value,
            ),
        ];
    }

    /** @return DomainEvent[] */
    private function cancelStandby(CancelSpecialPeriodCommand $command): array
    {
        $period = $this->standbyPeriodRepository->findById(
            new StandbyPeriodIdValueObject($command->periodId),
        ) ?? throw new StandbyPeriodException('Standby no encontrado.');

        $period->cancel();
        $this->standbyPeriodRepository->save($period);

        return [
            new StandbyCancelled(
                periodId:   (string) $period->id(),
                employeeId: (string) $period->employeeId(),
                startDate:  $period->startDate()->format('Y-m-d'),
                endDate:    $period->endDate()->format('Y-m-d'),
            ),
        ];
    }

    private function returnEmployeeFromVacation(VacationPeriod $period): void
    {
        $employee = $this->employeeRepository->findById($period->employeeId());

        if ($employee === null || $employee->status() !== EmployeeStatus::ON_VACATION) {
            return;
        }

        $anotherActive = $this->vacationPeriodRepository->findActiveByEmployeeId(
            $period->employeeId(),
            new DateTimeImmutable('today'),
        );

        if ($anotherActive !== null) {
            return;
        }

        $employee->returnFromVacation();
        $this->employeeRepository->save($employee);
    }
}
