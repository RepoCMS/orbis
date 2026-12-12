<?php

declare(strict_types=1);

namespace App\Support\Infrastructure\EventSubscriber;

use App\Inventory\Domain\Events\PartInstalled;
use App\Inventory\Domain\Events\PartRemoved;
use App\Inventory\Domain\Events\PartRepaired;
use App\Inventory\Domain\Events\PartTransformed;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Support\Domain\Entities\TicketAuditLog;
use App\Support\Domain\Repositories\TicketAuditLogRepositoryInterface;
use App\Support\Domain\ValueObjects\TicketAuditLogIdValueObject;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class SupportPartLifecycleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private TicketAuditLogRepositoryInterface $auditLogRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PartInstalled::class => 'onPartInstalled',
            PartRemoved::class => 'onPartRemoved',
            PartRepaired::class => 'onPartRepaired',
            PartTransformed::class => 'onPartTransformed',
        ];
    }

    public function onPartInstalled(PartInstalled $event): void
    {
        if ($event->ticketId === null) {
            return;
        }

        $this->record(
            ticketId: $event->ticketId,
            fieldName: 'part_installed',
            value: $event->partInstanceId,
            actorId: $event->actorId,
        );
    }

    public function onPartRemoved(PartRemoved $event): void
    {
        if ($event->ticketId === null) {
            return;
        }

        $this->record(
            ticketId: $event->ticketId,
            fieldName: 'part_removed',
            value: $event->partInstanceId,
            actorId: $event->actorId,
        );
    }

    public function onPartRepaired(PartRepaired $event): void
    {
        if ($event->ticketId === null) {
            return;
        }

        $this->record(
            ticketId: $event->ticketId,
            fieldName: 'part_repaired',
            value: $event->partInstanceId ?? $event->serializedStockId ?? $event->repairId ?? '',
            actorId: $event->actorId ?? 'system',
        );
    }

    public function onPartTransformed(PartTransformed $event): void
    {
        if ($event->ticketId === null) {
            return;
        }

        $this->record(
            ticketId: $event->ticketId,
            fieldName: 'part_transformed',
            value: $event->targetPartInstanceId ?? $event->sourcePartInstanceId ?? $event->transformationId,
            actorId: $event->actorId ?? 'system',
        );
    }

    private function record(string $ticketId, string $fieldName, string $value, string $actorId): void
    {
        $this->auditLogRepository->save(TicketAuditLog::record(
            id: new TicketAuditLogIdValueObject($this->idGenerator->generate()),
            ticketId: $ticketId,
            fieldName: $fieldName,
            oldValue: null,
            newValue: $value,
            changedBy: $actorId,
        ));
    }
}
