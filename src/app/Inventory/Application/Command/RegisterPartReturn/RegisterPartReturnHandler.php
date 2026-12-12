<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartReturn;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Entities\PartReturn;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Enums\PartReturnDestination;
use App\Inventory\Domain\Enums\PartReturnReason;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartReturnRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Inventory\Domain\ValueObjects\PartReturnIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class RegisterPartReturnHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartReturnRepositoryInterface $returnRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(RegisterPartReturnCommand $command): PartReturnIdValueObject
    {
        $partId = new PartInstanceIdValueObject($command->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);

        $destination = $this->destination($command->destination);
        $locationId = $command->destinationLocationId !== null
            ? new LocationIdValueObject($command->destinationLocationId)
            : null;

        $receivedAt = $command->receivedAt !== null
            ? $this->date($command->receivedAt)
            : new DateTimeImmutable();

        $returnId = new PartReturnIdValueObject($this->idGenerator->generate());
        $fromStatus = $part->status();

        $return = PartReturn::register(
            id: $returnId,
            partInstanceId: $partId,
            reason: $this->reason($command->reason),
            receivedAt: $receivedAt,
            receivedBy: new UserIdValueObject($command->receivedBy),
            destination: $destination,
            destinationLocationId: $locationId,
            ticketId: $command->ticketId,
            terminalAssignmentId: $command->terminalAssignmentId,
            diagnosis: $command->diagnosis,
            evidenceIds: $command->evidenceIds,
        );

        $this->transactionManager->begin();

        try {
            $this->applyDestination($part, $destination, $locationId);
            $this->partInstanceRepository->save($part);
            $this->returnRepository->save($return);

            $stock = $part->sourceSerializedStockId() !== null
                ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
                : null;

            if ($stock !== null) {
                $this->applyStockDestination($stock, $destination, $locationId);
                $this->serializedStockRepository->save($stock);
            }

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $partId,
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: PartLifecycleEventType::RETURNED,
                fromStatus: $fromStatus,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->receivedBy),
                terminalAssignmentId: $command->terminalAssignmentId,
                ticketId: $command->ticketId,
                reason: $command->reason,
                evidenceIds: $command->evidenceIds,
                occurredAt: $receivedAt,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new \App\Inventory\Domain\Events\PartReturned(
            partInstanceId: $command->partInstanceId,
            returnId: (string) $returnId,
            destination: $destination->value,
            ticketId: $command->ticketId,
            actorId: $command->receivedBy,
        ));

        return $returnId;
    }

    private function applyDestination(
        \App\Inventory\Domain\Entities\PartInstance $part,
        PartReturnDestination $destination,
        ?LocationIdValueObject $locationId,
    ): void {
        match ($destination) {
            PartReturnDestination::STOCK => $part->returnToStock($locationId ?? throw new InvalidPartInputException('La ubicación es obligatoria para retorno a stock.')),
            PartReturnDestination::LAB => $part->returnToLab($locationId ?? throw new InvalidPartInputException('La ubicación es obligatoria para retorno a laboratorio.')),
            PartReturnDestination::TRANSFORMATION => $part->pendingTransformation($locationId),
            PartReturnDestination::SCRAP => $part->scrap(PartInstanceStatus::SCRAPPED),
        };
    }

    private function applyStockDestination(
        \App\Inventory\Domain\Entities\SerializedStock $stock,
        PartReturnDestination $destination,
        ?LocationIdValueObject $locationId,
    ): void {
        match ($destination) {
            PartReturnDestination::STOCK => $stock->completeTransfer($locationId ?? throw new InvalidPartInputException('La ubicación es obligatoria para retorno a stock.')),
            PartReturnDestination::LAB, PartReturnDestination::TRANSFORMATION => $stock->markDamaged(),
            PartReturnDestination::SCRAP => $stock->markRemovedFromService(),
        };
    }

    private function reason(string $value): PartReturnReason
    {
        try {
            return PartReturnReason::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('reason', $value);
        }
    }

    private function destination(string $value): PartReturnDestination
    {
        try {
            return PartReturnDestination::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('destination', $value);
        }
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('receivedAt', $value);
        }
    }
}
