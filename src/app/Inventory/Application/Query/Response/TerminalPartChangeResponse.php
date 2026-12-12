<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartLifecycleEvent;

final readonly class TerminalPartChangeResponse
{
    public function __construct(
        public string $id,
        public string $partInstanceId,
        public string $eventType,
        public ?string $fromStatus,
        public ?string $toStatus,
        public ?string $modulePath,
        public ?string $positionCode,
        public ?string $ticketId,
        public ?string $reason,
        public string $occurredAt,
    ) {
    }

    public static function fromEntity(PartLifecycleEvent $event): self
    {
        return new self(
            id: (string) $event->id(),
            partInstanceId: (string) $event->partInstanceId(),
            eventType: $event->eventType()->value,
            fromStatus: $event->fromStatus()?->value,
            toStatus: $event->toStatus()?->value,
            modulePath: $event->modulePath(),
            positionCode: $event->positionCode(),
            ticketId: $event->ticketId(),
            reason: $event->reason(),
            occurredAt: $event->occurredAt()->format(DATE_ATOM),
        );
    }
}
