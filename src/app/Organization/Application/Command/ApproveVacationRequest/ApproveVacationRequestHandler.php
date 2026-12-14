<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\ApproveVacationRequest;

use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Events\VacationApproved;
use App\Organization\Domain\Events\VacationPeriodStarted;
use App\Organization\Domain\Exceptions\VacationPeriodException;
use App\Organization\Domain\Exceptions\VacationRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use App\Organization\Domain\ValueObjects\VacationRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use Throwable;

final readonly class ApproveVacationRequestHandler
{
    public function __construct(
        private VacationRequestRepositoryInterface $vacationRequestRepository,
        private VacationPeriodRepositoryInterface $vacationPeriodRepository,
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(ApproveVacationRequestCommand $command): void
    {
        $requestId    = new VacationRequestIdValueObject($command->requestId);
        $reviewedById = new EmployeeIdValueObject($command->reviewedBy);

        $vacationRequest = $this->vacationRequestRepository->findById($requestId)
            ?? throw new VacationRequestException('Solicitud de vacaciones no encontrada.');

        $this->employeeRepository->findById($reviewedById)
            ?? throw EmployeeNotFoundException::withId($command->reviewedBy);

        $vacationRequest->approve($reviewedById);

        $employee = $this->employeeRepository->findById($vacationRequest->employeeId())
            ?? throw EmployeeNotFoundException::withId((string) $vacationRequest->employeeId());

        if ($employee->isDeleted() || !$employee->status()->isEmployed()) {
            throw new VacationRequestException(
                'No se puede aprobar vacaciones para un empleado inactivo o eliminado.'
            );
        }

        $startDate = $vacationRequest->startDate();
        $endDate   = $vacationRequest->endDate();

        $vacationOverlap = $this->vacationPeriodRepository->findOverlapping(
            $vacationRequest->employeeId(),
            $startDate,
            $endDate,
        );

        $standbyOverlap = $this->standbyPeriodRepository->findOverlapping(
            $vacationRequest->employeeId(),
            $startDate,
            $endDate,
        );

        if ($vacationOverlap !== null || $standbyOverlap !== null) {
            throw new VacationPeriodException(
                'El empleado ya tiene un período que se solapa con las fechas de la solicitud.'
            );
        }

        $period = VacationPeriod::schedule(
            id:         new VacationPeriodIdValueObject($this->idGenerator->generate()),
            employeeId: $vacationRequest->employeeId(),
            startDate:  $startDate,
            endDate:    $endDate,
        );

        $this->transactionManager->begin();

        try {
            $this->vacationRequestRepository->save($vacationRequest);
            $this->vacationPeriodRepository->save($period);

            if ($period->status() === VacationPeriodStatus::IN_PROGRESS
                && $employee->status() === EmployeeStatus::ACTIVE
            ) {
                $employee->startVacation();
                $this->employeeRepository->save($employee);
            }

            $this->transactionManager->commit();
        } catch (Throwable $e) {
            $this->transactionManager->rollback();

            throw $e;
        }

        $this->publisher->publish(
            new VacationApproved(
                employeeId: (string) $vacationRequest->employeeId(),
                requestId:  $command->requestId,
                startDate:  $startDate->format('Y-m-d'),
                endDate:    $endDate->format('Y-m-d'),
            ),
            new VacationPeriodStarted(
                periodId:   (string) $period->id(),
                employeeId: (string) $period->employeeId(),
                startDate:  $period->startDate()->format('Y-m-d'),
                endDate:    $period->endDate()->format('Y-m-d'),
                status:     $period->status()->value,
            ),
        );
    }
}
