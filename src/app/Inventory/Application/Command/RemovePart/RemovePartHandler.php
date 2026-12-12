<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RemovePart;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstallationNotFoundException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class RemovePartHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartInstallationRepositoryInterface $installationRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(RemovePartCommand $command): void
    {
        $partId = new PartInstanceIdValueObject($command->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);

        $installation = $command->installationId !== null
            ? $this->installationRepository->findById(new PartInstallationIdValueObject($command->installationId))
            : $this->installationRepository->findActiveByPartInstance($partId);

        if ($installation === null) {
            throw $command->installationId !== null
                ? PartInstallationNotFoundException::withId($command->installationId)
                : PartInstallationNotFoundException::activeForPart($command->partInstanceId);
        }

        if ($installation->partInstanceId() === null || (string) $installation->partInstanceId() !== $command->partInstanceId) {
            throw new InvalidPartInputException('La instalación no pertenece a la parte indicada.');
        }

        if (!$installation->isActive()) {
            throw new InvalidPartInputException('La instalación ya está cerrada.');
        }

        $removedAt = $command->removedAt !== null ? $this->date($command->removedAt) : new DateTimeImmutable();
        $fromStatus = $part->status();
        $terminalAssignmentId = $installation->terminalAssignmentId();

        $this->transactionManager->begin();

        try {
            $installation->close(
                removedBy: new UserIdValueObject($command->removedBy),
                removedAt: $removedAt,
                removalReason: $command->removalReason,
                ticketId: $command->ticketId,
                evidenceIds: $command->evidenceIds,
            );
            $this->installationRepository->save($installation);

            $part->remove();
            $this->partInstanceRepository->save($part);

            $stock = $part->sourceSerializedStockId() !== null
                ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
                : null;
            if ($stock !== null) {
                $stock->markInTransit();
                $this->serializedStockRepository->save($stock);
            }

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $partId,
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: PartLifecycleEventType::REMOVED,
                fromStatus: $fromStatus,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->removedBy),
                terminalAssignmentId: $terminalAssignmentId,
                ticketId: $command->ticketId,
                reason: $command->removalReason,
                evidenceIds: $command->evidenceIds,
                occurredAt: $removedAt,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new \App\Inventory\Domain\Events\PartRemoved(
            partInstanceId: $command->partInstanceId,
            installationId: (string) $installation->id(),
            terminalAssignmentId: $terminalAssignmentId,
            ticketId: $command->ticketId,
            actorId: $command->removedBy,
            reason: $command->removalReason,
        ));
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('removedAt', $value);
        }
    }
}
