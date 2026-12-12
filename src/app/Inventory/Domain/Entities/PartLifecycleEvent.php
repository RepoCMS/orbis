<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use DateTimeImmutable;

/**
 * Append-only lifecycle event. It has no mutators and no delete operation.
 */
final class PartLifecycleEvent
{
    /** @param list<string> $evidenceIds */
    private function __construct(
        private PartLifecycleEventIdValueObject $id,
        private PartInstanceIdValueObject $partInstanceId,
        private ?PartNumberRevisionIdValueObject $partNumberRevisionId,
        private PartLifecycleEventType $eventType,
        private ?PartInstanceStatus $fromStatus,
        private ?PartInstanceStatus $toStatus,
        private ?string $terminalAssignmentId,
        private ?string $modulePath,
        private ?string $positionCode,
        private ?string $ticketId,
        private ?string $repairId,
        private ?string $transformationId,
        private UserIdValueObject $actorId,
        private ?string $reason,
        private array $evidenceIds,
        private DateTimeImmutable $occurredAt,
    ) {
    }

    /** @param list<string> $evidenceIds */
    public static function record(
        PartLifecycleEventIdValueObject $id,
        PartInstanceIdValueObject $partInstanceId,
        ?PartNumberRevisionIdValueObject $partNumberRevisionId,
        PartLifecycleEventType $eventType,
        ?PartInstanceStatus $fromStatus,
        ?PartInstanceStatus $toStatus,
        UserIdValueObject $actorId,
        ?string $terminalAssignmentId = null,
        ?string $modulePath = null,
        ?string $positionCode = null,
        ?string $ticketId = null,
        ?string $repairId = null,
        ?string $transformationId = null,
        ?string $reason = null,
        array $evidenceIds = [],
        ?DateTimeImmutable $occurredAt = null,
    ): self {
        return new self(
            id: $id,
            partInstanceId: $partInstanceId,
            partNumberRevisionId: $partNumberRevisionId,
            eventType: $eventType,
            fromStatus: $fromStatus,
            toStatus: $toStatus,
            terminalAssignmentId: $terminalAssignmentId,
            modulePath: $modulePath,
            positionCode: $positionCode,
            ticketId: $ticketId,
            repairId: $repairId,
            transformationId: $transformationId,
            actorId: $actorId,
            reason: $reason,
            evidenceIds: $evidenceIds,
            occurredAt: $occurredAt ?? new DateTimeImmutable(),
        );
    }

    public function id(): PartLifecycleEventIdValueObject
    {
        return $this->id;
    }

    public function partInstanceId(): PartInstanceIdValueObject
    {
        return $this->partInstanceId;
    }

    public function partNumberRevisionId(): ?PartNumberRevisionIdValueObject
    {
        return $this->partNumberRevisionId;
    }

    public function eventType(): PartLifecycleEventType
    {
        return $this->eventType;
    }

    public function fromStatus(): ?PartInstanceStatus
    {
        return $this->fromStatus;
    }

    public function toStatus(): ?PartInstanceStatus
    {
        return $this->toStatus;
    }

    public function terminalAssignmentId(): ?string
    {
        return $this->terminalAssignmentId;
    }

    public function modulePath(): ?string
    {
        return $this->modulePath;
    }

    public function positionCode(): ?string
    {
        return $this->positionCode;
    }

    public function ticketId(): ?string
    {
        return $this->ticketId;
    }

    public function repairId(): ?string
    {
        return $this->repairId;
    }

    public function transformationId(): ?string
    {
        return $this->transformationId;
    }

    public function actorId(): UserIdValueObject
    {
        return $this->actorId;
    }

    public function reason(): ?string
    {
        return $this->reason;
    }

    /** @return list<string> */
    public function evidenceIds(): array
    {
        return $this->evidenceIds;
    }

    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
