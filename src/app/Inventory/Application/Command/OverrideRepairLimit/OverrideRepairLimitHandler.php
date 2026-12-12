<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\OverrideRepairLimit;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class OverrideRepairLimitHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(OverrideRepairLimitCommand $command): void
    {
        $partId = new PartInstanceIdValueObject($command->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);

        $actorId = new UserIdValueObject($command->actorId);

        $this->transactionManager->begin();

        try {
            $part->authorizeOverride($actorId);
            $this->partInstanceRepository->save($part);

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $partId,
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: PartLifecycleEventType::OVERRIDE_GRANTED,
                fromStatus: $part->status(),
                toStatus: $part->status(),
                actorId: $actorId,
                reason: $command->reason,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
