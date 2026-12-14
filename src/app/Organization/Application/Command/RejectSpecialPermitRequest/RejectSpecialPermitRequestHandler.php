<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\RejectSpecialPermitRequest;

use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Events\SpecialPermitRejected;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;

final readonly class RejectSpecialPermitRequestHandler
{
    public function __construct(
        private SpecialPermitRequestRepositoryInterface $specialPermitRequestRepository,
        private EmployeeRepositoryInterface $employeeRepository,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(RejectSpecialPermitRequestCommand $command): void
    {
        $requestId = new SpecialPermitRequestIdValueObject($command->requestId);
        $reviewedById = new EmployeeIdValueObject($command->reviewedByEmployeeId);

        $request = $this->specialPermitRequestRepository->findById($requestId)
            ?? throw new SpecialPermitRequestException('Solicitud de permiso no encontrada.');

        $this->employeeRepository->findById($reviewedById)
            ?? throw EmployeeNotFoundException::withId($command->reviewedByEmployeeId);

        $request->reject($reviewedById, $command->reason);

        $this->transactionManager->begin();

        try {
            $this->specialPermitRequestRepository->save($request);

            $this->publisher->publish(new SpecialPermitRejected(
                requestId: (string) $request->id(),
                employeeId: (string) $request->employeeId(),
                type: $request->type()->value,
                startDate: $request->startDate()->format('Y-m-d'),
                endDate: $request->endDate()->format('Y-m-d'),
                rejectionReason: $request->rejectionReason() ?? $command->reason,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
