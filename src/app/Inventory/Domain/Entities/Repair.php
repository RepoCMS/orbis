<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\RepairPriority;
use App\Inventory\Domain\Enums\RepairResult;
use App\Inventory\Domain\Enums\RepairStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use DateTimeImmutable;

/**
 * Laboratory repair. Legacy repairs keep serializedStockId; new repairs use
 * partInstanceId. At least one of the two references must exist.
 */
final class Repair
{
    public function __construct(
        private RepairIdValueObject $id,
        private ?SerializedStockIdValueObject $serializedStockId,
        private LocationIdValueObject $laboratoryId,
        private UserIdValueObject $assignedById,
        private ?UserIdValueObject $technicianId,
        private RepairStatus $status,
        private RepairPriority $priority,
        private ?string $notes,
        private DateTimeImmutable $createdAt,
        private ?DateTimeImmutable $startedAt,
        private ?DateTimeImmutable $completedAt,
        private ?PartInstanceIdValueObject $partInstanceId = null,
        private int $repairNumber = 1,
        private ?string $diagnosis = null,
        private ?string $actions = null,
        private ?string $tests = null,
        private RepairResult $result = RepairResult::PENDING,
        private ?string $cost = null,
        private ?UserIdValueObject $approvedBy = null,
    ) {
        if ($serializedStockId === null && $partInstanceId === null) {
            throw new InventoryDomainException('A repair requires a serialized stock or part instance reference.');
        }

        if ($repairNumber < 1) {
            throw new InventoryDomainException('Repair number must be positive.');
        }
    }

    public static function assign(
        RepairIdValueObject $id,
        SerializedStockIdValueObject $serializedStockId,
        LocationIdValueObject $laboratoryId,
        UserIdValueObject $assignedById,
        ?string $notes = null,
        RepairPriority $priority = RepairPriority::NORMAL,
        ?PartInstanceIdValueObject $partInstanceId = null,
        int $repairNumber = 1,
    ): self {
        return new self(
            id: $id,
            serializedStockId: $serializedStockId,
            laboratoryId: $laboratoryId,
            assignedById: $assignedById,
            technicianId: null,
            status: RepairStatus::PENDING,
            priority: $priority,
            notes: $notes,
            createdAt: new DateTimeImmutable(),
            startedAt: null,
            completedAt: null,
            partInstanceId: $partInstanceId,
            repairNumber: $repairNumber,
        );
    }

    public static function openForPart(
        RepairIdValueObject $id,
        PartInstanceIdValueObject $partInstanceId,
        LocationIdValueObject $laboratoryId,
        UserIdValueObject $assignedById,
        ?string $notes = null,
        RepairPriority $priority = RepairPriority::NORMAL,
        int $repairNumber = 1,
    ): self {
        return new self(
            id: $id,
            serializedStockId: null,
            laboratoryId: $laboratoryId,
            assignedById: $assignedById,
            technicianId: null,
            status: RepairStatus::PENDING,
            priority: $priority,
            notes: $notes,
            createdAt: new DateTimeImmutable(),
            startedAt: null,
            completedAt: null,
            partInstanceId: $partInstanceId,
            repairNumber: $repairNumber,
        );
    }

    public function id(): RepairIdValueObject
    {
        return $this->id;
    }

    public function serializedStockId(): ?SerializedStockIdValueObject
    {
        return $this->serializedStockId;
    }

    public function partInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->partInstanceId;
    }

    public function laboratoryId(): LocationIdValueObject
    {
        return $this->laboratoryId;
    }

    public function assignedById(): UserIdValueObject
    {
        return $this->assignedById;
    }

    public function technicianId(): ?UserIdValueObject
    {
        return $this->technicianId;
    }

    public function status(): RepairStatus
    {
        return $this->status;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function priority(): RepairPriority
    {
        return $this->priority;
    }

    public function repairNumber(): int
    {
        return $this->repairNumber;
    }

    public function diagnosis(): ?string
    {
        return $this->diagnosis;
    }

    public function actions(): ?string
    {
        return $this->actions;
    }

    public function tests(): ?string
    {
        return $this->tests;
    }

    public function result(): RepairResult
    {
        return $this->result;
    }

    public function cost(): ?string
    {
        return $this->cost;
    }

    public function approvedBy(): ?UserIdValueObject
    {
        return $this->approvedBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function startedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function completedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function isPending(): bool
    {
        return $this->status === RepairStatus::PENDING;
    }

    public function isInProgress(): bool
    {
        return $this->status === RepairStatus::IN_PROGRESS;
    }

    public function isCompleted(): bool
    {
        return $this->status === RepairStatus::COMPLETED;
    }

    public function start(UserIdValueObject $technicianId): void
    {
        if (!$this->isPending()) {
            throw new InventoryDomainException('Only a pending repair can be started.');
        }

        $this->technicianId = $technicianId;
        $this->status       = RepairStatus::IN_PROGRESS;
        $this->startedAt    = new DateTimeImmutable();
    }

    public function complete(
        ?string $notes = null,
        ?string $diagnosis = null,
        ?string $actions = null,
        ?string $tests = null,
        ?string $cost = null,
        ?UserIdValueObject $approvedBy = null,
    ): void {
        if (!in_array($this->status, [RepairStatus::PENDING, RepairStatus::IN_PROGRESS], true)) {
            throw new InventoryDomainException('Only a pending or in-progress repair can be completed.');
        }

        if ($cost !== null && (float) $cost < 0) {
            throw new InventoryDomainException('Repair cost cannot be negative.');
        }

        $this->status      = RepairStatus::COMPLETED;
        $this->result      = RepairResult::REPAIRED;
        $this->completedAt = new DateTimeImmutable();
        $this->diagnosis   = $diagnosis;
        $this->actions     = $actions;
        $this->tests       = $tests;
        $this->cost        = $cost;
        $this->approvedBy  = $approvedBy;

        if ($notes !== null) {
            $this->notes = $notes;
        }
    }

    public function markUnrepairable(?string $notes = null): void
    {
        if (!in_array($this->status, [RepairStatus::PENDING, RepairStatus::IN_PROGRESS], true)) {
            throw new InventoryDomainException('Only a pending or in-progress repair can be marked unrepairable.');
        }

        $this->status      = RepairStatus::UNREPAIRABLE;
        $this->result      = RepairResult::NOT_REPAIRABLE;
        $this->completedAt = new DateTimeImmutable();

        if ($notes !== null) {
            $this->notes = $notes;
        }
    }
}
