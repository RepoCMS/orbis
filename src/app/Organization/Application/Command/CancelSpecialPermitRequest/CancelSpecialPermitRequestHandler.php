<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CancelSpecialPermitRequest;

use App\Organization\Domain\Events\SpecialPermitCancelled;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;

final readonly class CancelSpecialPermitRequestHandler
{
    public function __construct(
        private SpecialPermitRequestRepositoryInterface $specialPermitRequestRepository,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(CancelSpecialPermitRequestCommand $command): void
    {
        $requestId = new SpecialPermitRequestIdValueObject($command->requestId);

        $request = $this->specialPermitRequestRepository->findById($requestId)
            ?? throw new SpecialPermitRequestException('Solicitud de permiso no encontrada.');

        $request->cancel();

        $this->transactionManager->begin();

        try {
            $this->specialPermitRequestRepository->save($request);

            $this->publisher->publish(new SpecialPermitCancelled(
                requestId: (string) $request->id(),
                employeeId: (string) $request->employeeId(),
                type: $request->type()->value,
                startDate: $request->startDate()->format('Y-m-d'),
                endDate: $request->endDate()->format('Y-m-d'),
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
