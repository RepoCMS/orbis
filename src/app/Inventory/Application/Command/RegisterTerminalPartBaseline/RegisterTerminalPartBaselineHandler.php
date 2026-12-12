<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterTerminalPartBaseline;

use App\Client\Domain\Repositories\TerminalAssignmentRepositoryInterface;
use App\Client\Domain\ValueObjects\TerminalAssignmentIdValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartInstance;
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
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class RegisterTerminalPartBaselineHandler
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
    ) {
    }

    /** @return list<PartInstallationIdValueObject> */
    public function __invoke(RegisterTerminalPartBaselineCommand $command): array
    {
        $terminalAssignmentId = new TerminalAssignmentIdValueObject($command->terminalAssignmentId);
        if ($this->terminalAssignmentRepository->findById($terminalAssignmentId) === null) {
            throw new InvalidPartInputException('La asignación de terminal no existe.');
        }

        $actorId = new UserIdValueObject($command->actorId);
        $ids = [];

        $this->transactionManager->begin();

        try {
            foreach ($command->items as $item) {
                $existing = $this->installationRepository->findActiveByPosition(
                    $command->terminalAssignmentId,
                    $item->modulePath,
                    $item->positionCode,
                );

                if ($existing !== null) {
                    if ($this->isSameInstallation($existing, $item)) {
                        $ids[] = $existing->id();
                        continue;
                    }

                    throw PartInstallationConflictException::positionOccupied(
                        $command->terminalAssignmentId,
                        $item->modulePath,
                        $item->positionCode,
                    );
                }

                $part = $this->resolvePart($item);
                $installedAt = $item->installedAt !== null
                    ? $this->date($item->installedAt)
                    : new DateTimeImmutable();

                $revision = $part?->currentRevisionId() !== null
                    ? $this->revisionRepository->findById($part->currentRevisionId())
                    : null;

                $installation = PartInstallation::open(
                    id: new PartInstallationIdValueObject($this->idGenerator->generate()),
                    partInstanceId: $part?->id(),
                    terminalAssignmentId: $command->terminalAssignmentId,
                    moduleNodeId: $item->moduleNodeId,
                    modulePath: $item->modulePath,
                    positionCode: $item->positionCode,
                    partNumberRevisionId: $part?->currentRevisionId(),
                    partNumberSnapshot: $item->partNumberSnapshot ?? $revision?->partNumber(),
                    partSerialSnapshot: $item->partSerialSnapshot ?? $part?->serial(),
                    source: $this->source($item->source),
                    status: $this->status($item->status),
                    installedBy: $actorId,
                    installedAt: $installedAt,
                );

                $this->installationRepository->save($installation);
                $ids[] = $installation->id();

                if ($part === null) {
                    continue;
                }

                $fromStatus = $part->status();
                $part->install($command->terminalAssignmentId);
                $this->partInstanceRepository->save($part);

                if ($part->sourceSerializedStockId() !== null) {
                    $stock = $this->serializedStockRepository->findById($part->sourceSerializedStockId());
                    if ($stock !== null) {
                        $stock->markInstalled();
                        $this->serializedStockRepository->save($stock);
                    }
                }

                $this->eventRepository->save(PartLifecycleEvent::record(
                    id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                    partInstanceId: $part->id(),
                    partNumberRevisionId: $part->currentRevisionId(),
                    eventType: PartLifecycleEventType::INSTALLED,
                    fromStatus: $fromStatus,
                    toStatus: $part->status(),
                    actorId: $actorId,
                    terminalAssignmentId: $command->terminalAssignmentId,
                    modulePath: $item->modulePath,
                    positionCode: $item->positionCode,
                    ticketId: null,
                    evidenceIds: [],
                    occurredAt: $installedAt,
                ));
            }

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $ids;
    }

    private function resolvePart(TerminalBaselineItem $item): ?PartInstance
    {
        if ($item->partInstanceId === null) {
            return null;
        }

        $partId = new PartInstanceIdValueObject($item->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($item->partInstanceId);

        if ($part->isInstalled()) {
            throw PartInstallationConflictException::partAlreadyInstalled($item->partInstanceId);
        }

        return $part;
    }

    private function isSameInstallation(PartInstallation $installation, TerminalBaselineItem $item): bool
    {
        $existingPartId = $installation->partInstanceId() !== null
            ? (string) $installation->partInstanceId()
            : null;

        if ($existingPartId !== $item->partInstanceId) {
            return false;
        }

        return $installation->partSerialSnapshot() === $item->partSerialSnapshot
            || $item->partSerialSnapshot === null;
    }

    private function source(?string $value): PartInstallationSource
    {
        if ($value === null) {
            return PartInstallationSource::BASELINE;
        }

        try {
            return PartInstallationSource::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('source', $value);
        }
    }

    private function status(?string $value): PartInstallationStatus
    {
        if ($value === null) {
            return PartInstallationStatus::ESTIMATED;
        }

        try {
            return PartInstallationStatus::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('status', $value);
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
