<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\InstallPart;

use App\Client\Domain\Repositories\TerminalAssignmentRepositoryInterface;
use App\Client\Domain\ValueObjects\TerminalAssignmentIdValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class InstallPartHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartInstallationRepositoryInterface $installationRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private TerminalAssignmentRepositoryInterface $terminalAssignmentRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(InstallPartCommand $command): PartInstallationIdValueObject
    {
        $partId = new PartInstanceIdValueObject($command->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);

        $terminalAssignmentId = new TerminalAssignmentIdValueObject($command->terminalAssignmentId);
        if ($this->terminalAssignmentRepository->findById($terminalAssignmentId) === null) {
            throw new InvalidPartInputException('La asignación de terminal no existe.');
        }

        if ($this->installationRepository->findActiveByPartInstance($partId) !== null) {
            throw PartInstallationConflictException::partAlreadyInstalled($command->partInstanceId);
        }

        $position = $this->installationRepository->findActiveByPosition(
            $command->terminalAssignmentId,
            $command->modulePath,
            $command->positionCode,
        );
        if ($position !== null) {
            throw PartInstallationConflictException::positionOccupied(
                $command->terminalAssignmentId,
                $command->modulePath,
                $command->positionCode,
            );
        }

        $fromStatus = $part->status();
        $installedAt = $command->installedAt !== null
            ? $this->date($command->installedAt)
            : new DateTimeImmutable();

        $installationId = new PartInstallationIdValueObject($this->idGenerator->generate());
        $revision = $this->revisionRepository->findById($part->currentRevisionId());

        $installation = PartInstallation::open(
            id: $installationId,
            partInstanceId: $partId,
            terminalAssignmentId: $command->terminalAssignmentId,
            moduleNodeId: $command->moduleNodeId,
            modulePath: $command->modulePath,
            positionCode: $command->positionCode,
            partNumberRevisionId: $part->currentRevisionId(),
            partNumberSnapshot: $command->partNumberSnapshot ?? $revision?->partNumber(),
            partSerialSnapshot: $command->partSerialSnapshot ?? $part->serial(),
            source: $this->source($command->source),
            status: PartInstallationStatus::CONFIRMED,
            installedBy: new UserIdValueObject($command->installedBy),
            installedAt: $installedAt,
            ticketId: $command->ticketId,
            evidenceIds: $command->evidenceIds,
        );

        $this->transactionManager->begin();

        try {
            $part->install($command->terminalAssignmentId);
            $this->partInstanceRepository->save($part);
            $this->installationRepository->save($installation);

            $stock = $part->sourceSerializedStockId() !== null
                ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
                : null;
            if ($stock !== null) {
                $stock->markInstalled();
                $this->serializedStockRepository->save($stock);
            }

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $partId,
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: PartLifecycleEventType::INSTALLED,
                fromStatus: $fromStatus,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->installedBy),
                terminalAssignmentId: $command->terminalAssignmentId,
                modulePath: $command->modulePath,
                positionCode: $command->positionCode,
                ticketId: $command->ticketId,
                evidenceIds: $command->evidenceIds,
                occurredAt: $installedAt,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new \App\Inventory\Domain\Events\PartInstalled(
            partInstanceId: $command->partInstanceId,
            installationId: (string) $installationId,
            terminalAssignmentId: $command->terminalAssignmentId,
            modulePath: $command->modulePath,
            positionCode: $command->positionCode,
            ticketId: $command->ticketId,
            actorId: $command->installedBy,
        ));

        return $installationId;
    }

    private function source(string $value): PartInstallationSource
    {
        try {
            return PartInstallationSource::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('source', $value);
        }
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('installedAt', $value);
        }
    }
}
