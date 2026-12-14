<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CreateSpecialPermitRequest;

use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Events\SpecialPermitRequested;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class CreateSpecialPermitRequestHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private SpecialPermitRequestRepositoryInterface $specialPermitRequestRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(CreateSpecialPermitRequestCommand $command): string
    {
        $employeeId = new EmployeeIdValueObject($command->employeeId);
        $employee = $this->employeeRepository->findById($employeeId);

        if ($employee === null || $employee->isDeleted()) {
            throw EmployeeNotFoundException::withId($command->employeeId);
        }

        if (!$employee->status()->isEmployed()) {
            throw new SpecialPermitRequestException('No se puede solicitar un permiso para un empleado inactivo.');
        }

        $type = SpecialPermitType::tryFrom($command->type)
            ?? throw new SpecialPermitRequestException('Tipo de permiso inválido.');

        $requestedById = null;
        if ($command->requestedByEmployeeId !== null && $command->requestedByEmployeeId !== '') {
            $requestedById = new EmployeeIdValueObject($command->requestedByEmployeeId);
            $this->employeeRepository->findById($requestedById)
                ?? throw EmployeeNotFoundException::withId($command->requestedByEmployeeId);
        }

        $startDate = new DateTimeImmutable($command->startDate);
        $endDate = new DateTimeImmutable($command->endDate);

        $request = SpecialPermitRequest::request(
            id: new SpecialPermitRequestIdValueObject($this->idGenerator->generate()),
            employeeId: $employeeId,
            type: $type,
            startDate: $startDate,
            endDate: $endDate,
            reason: $command->reason,
            requestedBy: $requestedById,
        );

        $this->transactionManager->begin();

        try {
            $this->specialPermitRequestRepository->save($request);

            $this->publisher->publish(new SpecialPermitRequested(
                requestId: (string) $request->id(),
                employeeId: (string) $request->employeeId(),
                type: $request->type()->value,
                startDate: $request->startDate()->format('Y-m-d'),
                endDate: $request->endDate()->format('Y-m-d'),
                reason: $request->reason(),
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return (string) $request->id();
    }
}
