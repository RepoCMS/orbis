<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CompleteRepair;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\RepairNotFoundException;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Entities\Repair;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Enums\RepairResult;
use App\Inventory\Domain\Events\PartRepaired;
use App\Inventory\Domain\Events\RepairLimitReached;
use App\Inventory\Domain\Exceptions\RepairLimitReachedException;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CompleteRepairHandler
{
    public function __construct(
        private RepairRepositoryInterface $repairRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(CompleteRepairCommand $command): void
    {
        $id = new RepairIdValueObject($command->id);
        $repair = $this->repairRepository->findById($id)
            ?? throw RepairNotFoundException::withId($command->id);

        if ($command->result !== RepairResult::REPAIRED->value) {
            throw new InvalidPartInputException('CompleteRepair solo admite result=repaired.');
        }

        $approvedBy = $command->approvedBy !== null ? new UserIdValueObject($command->approvedBy) : null;
        $event = null;

        $this->transactionManager->begin();

        try {
            $repair->complete(
                notes: $command->completionNotes,
                diagnosis: $command->diagnosis,
                actions: $command->actions,
                tests: $command->tests,
                cost: $command->cost,
                approvedBy: $approvedBy,
            );
            $this->repairRepository->save($repair);

            if ($repair->partInstanceId() !== null) {
                $event = $this->completePartRepair($repair, $command, $approvedBy);
            } else {
                $event = $this->completeLegacyRepair($repair, $command);
            }

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        if ($event !== null) {
            $this->eventPublisher->publish($event);
        }
    }

    private function completePartRepair(
        Repair $repair,
        CompleteRepairCommand $command,
        ?UserIdValueObject $approvedBy,
    ): PartRepaired {
        $partId = $repair->partInstanceId();
        if ($partId === null) {
            throw new InvalidPartInputException('La reparación no tiene parte asociada.');
        }

        $part = $this->partInstanceRepository->findById($partId)
            ?? throw new InvalidPartInputException('La parte de la reparación no existe.');

        try {
            $part->assertCanBeIntervened($approvedBy);
        } catch (RepairLimitReachedException $e) {
            $this->eventPublisher->publish(new RepairLimitReached(
                partInstanceId: (string) $part->id(),
                reconditionCount: $part->reconditionCount(),
                maxReconditionSnapshot: $part->maxReconditionSnapshot(),
            ));
            throw $e;
        }

        $fromStatus = $part->status();
        $part->completeRepair();
        if ($part->overrideGrantedBy() !== null) {
            $part->consumeOverride();
        }
        $this->partInstanceRepository->save($part);

        $stock = $part->sourceSerializedStockId() !== null
            ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
            : null;
        if ($stock !== null) {
            $stock->release();
            $stock->incrementRepairCount();
            $this->serializedStockRepository->save($stock);
        }

        if ($command->actorId !== null) {
            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $part->id(),
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: PartLifecycleEventType::REPAIRED,
                fromStatus: $fromStatus,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->actorId),
                repairId: $command->id,
                evidenceIds: $command->evidenceIds,
            ));
        }

        return new PartRepaired(
            serializedStockId: $part->sourceSerializedStockId() !== null ? (string) $part->sourceSerializedStockId() : null,
            partInstanceId: (string) $part->id(),
            partNumberRevisionId: (string) $part->currentRevisionId(),
            repairId: $command->id,
            technicianId: $repair->technicianId() !== null ? (string) $repair->technicianId() : null,
            actorId: $command->actorId,
        );
    }

    private function completeLegacyRepair(Repair $repair, CompleteRepairCommand $command): ?PartRepaired
    {
        if ($repair->serializedStockId() === null) {
            return null;
        }

        $stock = $this->serializedStockRepository->findById($repair->serializedStockId());
        if ($stock !== null) {
            $stock->release();
            $stock->incrementRepairCount();
            $this->serializedStockRepository->save($stock);
        }

        return new PartRepaired(
            serializedStockId: (string) $repair->serializedStockId(),
            repairId: $command->id,
            technicianId: $repair->technicianId() !== null ? (string) $repair->technicianId() : null,
            actorId: $command->actorId,
        );
    }
}
