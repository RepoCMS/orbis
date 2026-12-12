<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartLifecycleEvent;

final readonly class PartLifecycleEventResponse
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $id,
        public string $partInstanceId,
        public ?string $partNumberRevisionId,
        public string $eventType,
        public ?string $fromStatus,
        public ?string $toStatus,
        public ?string $terminalAssignmentId,
        public ?string $modulePath,
        public ?string $positionCode,
        public ?string $ticketId,
        public ?string $repairId,
        public ?string $transformationId,
        public string $actorId,
        public ?string $reason,
        public array $evidenceIds,
        public string $occurredAt,
    ) {
    }

    public static function fromEntity(PartLifecycleEvent $event): self
    {
        return new self(
            id:                   (string) $event->id(),
            partInstanceId:       (string) $event->partInstanceId(),
            partNumberRevisionId: $event->partNumberRevisionId() !== null ? (string) $event->partNumberRevisionId() : null,
            eventType:            $event->eventType()->value,
            fromStatus:           $event->fromStatus()?->value,
            toStatus:             $event->toStatus()?->value,
            terminalAssignmentId: $event->terminalAssignmentId(),
            modulePath:           $event->modulePath(),
            positionCode:         $event->positionCode(),
            ticketId:             $event->ticketId(),
            repairId:             $event->repairId(),
            transformationId:     $event->transformationId(),
            actorId:              (string) $event->actorId(),
            reason:               $event->reason(),
            evidenceIds:          $event->evidenceIds(),
            occurredAt:           $event->occurredAt()->format('Y-m-d H:i:s'),
        );
    }
}
