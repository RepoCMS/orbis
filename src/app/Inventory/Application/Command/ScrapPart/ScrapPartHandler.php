<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\ScrapPart;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Events\PartScrapped;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class ScrapPartHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(ScrapPartCommand $command): void
    {
        $partId = new PartInstanceIdValueObject($command->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);

        $status = $this->status($command->disposition);
        $fromStatus = $part->status();

        $this->transactionManager->begin();

        try {
            $part->scrap($status);
            $this->partInstanceRepository->save($part);

            $stock = $part->sourceSerializedStockId() !== null
                ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
                : null;
            if ($stock !== null) {
                $stock->markRemovedFromService();
                $this->serializedStockRepository->save($stock);
            }

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $partId,
                partNumberRevisionId: $part->currentRevisionId(),
                eventType: $this->eventType($status),
                fromStatus: $fromStatus,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->actorId),
                reason: $command->reason,
                evidenceIds: $command->evidenceIds,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new PartScrapped(
            partInstanceId: $command->partInstanceId,
            disposition: $status->value,
            actorId: $command->actorId,
            reason: $command->reason,
        ));
    }

    private function status(string $value): PartInstanceStatus
    {
        try {
            $status = PartInstanceStatus::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('disposition', $value);
        }

        if (!in_array($status, [PartInstanceStatus::SCRAPPED, PartInstanceStatus::LOST, PartInstanceStatus::CONSUMED], true)) {
            throw new InvalidPartInputException('La disposición debe ser scrapped, lost o consumed.');
        }

        return $status;
    }

    private function eventType(PartInstanceStatus $status): PartLifecycleEventType
    {
        return match ($status) {
            PartInstanceStatus::LOST => PartLifecycleEventType::LOST,
            PartInstanceStatus::CONSUMED => PartLifecycleEventType::CONSUMED,
            default => PartLifecycleEventType::SCRAPPED,
        };
    }
}
