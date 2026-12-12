<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\Exceptions\RepairLimitReachedException;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use DateTimeImmutable;

/**
 * Traceability record for a physical part. SerializedStock remains the stock
 * ledger during phase 1; this entity owns lifecycle and history.
 */
final class PartInstance
{
    private ?DateTimeImmutable $removedAt = null;
    private ?DateTimeImmutable $overrideGrantedAt = null;
    private ?UserIdValueObject $overrideGrantedBy = null;

    private function __construct(
        private PartInstanceIdValueObject $id,
        private ProductIdValueObject $productId,
        private string $serial,
        private PartNumberRevisionIdValueObject $currentRevisionId,
        private PartCondition $conditionInternal,
        private CommercialCondition $conditionCommercial,
        private int $reconditionCount,
        private int $maxReconditionSnapshot,
        private int $failureCount,
        private PartInstanceStatus $status,
        private ?LocationIdValueObject $currentLocationId,
        private ?string $currentTerminalAssignmentId,
        private ?PartInstanceIdValueObject $sourcePartInstanceId,
        private ?SerializedStockIdValueObject $sourceSerializedStockId,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function register(
        PartInstanceIdValueObject $id,
        ProductIdValueObject $productId,
        string $serial,
        PartNumberRevisionIdValueObject $currentRevisionId,
        PartCondition $conditionInternal = PartCondition::NEW,
        CommercialCondition $conditionCommercial = CommercialCondition::NEW,
        ?SerializedStockIdValueObject $sourceSerializedStockId = null,
        ?LocationIdValueObject $currentLocationId = null,
        ?PartInstanceIdValueObject $sourcePartInstanceId = null,
        int $reconditionCount = 0,
        int $maxReconditionSnapshot = 5,
    ): self {
        $serial = trim($serial);

        if ($serial === '') {
            throw new InventoryDomainException('Part serial cannot be empty.');
        }

        if ($reconditionCount < 0 || $maxReconditionSnapshot < 0) {
            throw new InventoryDomainException('Recondition counters cannot be negative.');
        }

        self::assertCommercialCondition($conditionInternal, $conditionCommercial, $reconditionCount);

        $now = new DateTimeImmutable();

        return new self(
            id: $id,
            productId: $productId,
            serial: $serial,
            currentRevisionId: $currentRevisionId,
            conditionInternal: $conditionInternal,
            conditionCommercial: $conditionCommercial,
            reconditionCount: $reconditionCount,
            maxReconditionSnapshot: $maxReconditionSnapshot,
            failureCount: 0,
            status: $currentLocationId !== null ? PartInstanceStatus::IN_STOCK : PartInstanceStatus::REGISTERED,
            currentLocationId: $currentLocationId,
            currentTerminalAssignmentId: null,
            sourcePartInstanceId: $sourcePartInstanceId,
            sourceSerializedStockId: $sourceSerializedStockId,
            createdAt: $now,
            updatedAt: $now,
        );
    }

    public function id(): PartInstanceIdValueObject
    {
        return $this->id;
    }

    public function productId(): ProductIdValueObject
    {
        return $this->productId;
    }

    public function serial(): string
    {
        return $this->serial;
    }

    public function currentRevisionId(): PartNumberRevisionIdValueObject
    {
        return $this->currentRevisionId;
    }

    public function conditionInternal(): PartCondition
    {
        return $this->conditionInternal;
    }

    public function conditionCommercial(): CommercialCondition
    {
        return $this->conditionCommercial;
    }

    public function reconditionCount(): int
    {
        return $this->reconditionCount;
    }

    public function maxReconditionSnapshot(): int
    {
        return $this->maxReconditionSnapshot;
    }

    public function failureCount(): int
    {
        return $this->failureCount;
    }

    public function status(): PartInstanceStatus
    {
        return $this->status;
    }

    public function currentLocationId(): ?LocationIdValueObject
    {
        return $this->currentLocationId;
    }

    public function currentTerminalAssignmentId(): ?string
    {
        return $this->currentTerminalAssignmentId;
    }

    public function sourcePartInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->sourcePartInstanceId;
    }

    public function sourceSerializedStockId(): ?SerializedStockIdValueObject
    {
        return $this->sourceSerializedStockId;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function overrideGrantedAt(): ?DateTimeImmutable
    {
        return $this->overrideGrantedAt;
    }

    public function overrideGrantedBy(): ?UserIdValueObject
    {
        return $this->overrideGrantedBy;
    }

    public function isInstalled(): bool
    {
        return $this->status === PartInstanceStatus::INSTALLED;
    }

    public function install(string $terminalAssignmentId): void
    {
        if ($this->isInstalled()) {
            throw new InventoryDomainException('Part is already installed.');
        }

        if (!$this->status->isAvailableForInstallation()) {
            throw new InventoryDomainException(sprintf('Part cannot be installed from status "%s".', $this->status->value));
        }

        $terminalAssignmentId = trim($terminalAssignmentId);
        if ($terminalAssignmentId === '') {
            throw new InventoryDomainException('Terminal assignment ID is required.');
        }

        $this->status = PartInstanceStatus::INSTALLED;
        $this->currentTerminalAssignmentId = $terminalAssignmentId;
        $this->currentLocationId = null;
        $this->touch();
    }

    public function remove(): void
    {
        if (!$this->isInstalled()) {
            throw new InventoryDomainException('Only an installed part can be removed.');
        }

        $this->status = PartInstanceStatus::REMOVED;
        $this->currentTerminalAssignmentId = null;
        $this->removedAt = new DateTimeImmutable();
        $this->touch();
    }

    public function sendToLab(LocationIdValueObject $laboratoryId): void
    {
        if ($this->status->isTerminal() || $this->isInstalled()) {
            throw new InventoryDomainException('Part cannot be sent to lab in its current status.');
        }

        $this->status = PartInstanceStatus::IN_LAB;
        $this->currentLocationId = $laboratoryId;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function completeRepair(): void
    {
        if (!in_array($this->status, [PartInstanceStatus::IN_LAB, PartInstanceStatus::REMOVED], true)) {
            throw new InventoryDomainException('Only a part in lab or removed can complete a repair.');
        }

        $this->reconditionCount++;
        $this->conditionInternal = PartCondition::REPAIRED;
        if ($this->conditionCommercial === CommercialCondition::NEW) {
            $this->conditionCommercial = CommercialCondition::REFURBISHED;
        }
        $this->status = PartInstanceStatus::REPAIRED;
        $this->touch();
    }

    public function registerFailure(): void
    {
        $this->failureCount++;
        $this->touch();
    }

    public function returnToStock(LocationIdValueObject $locationId): void
    {
        $this->assertCanReturn();
        $this->status = PartInstanceStatus::IN_STOCK;
        $this->currentLocationId = $locationId;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function returnToLab(LocationIdValueObject $locationId): void
    {
        $this->assertCanReturn();
        $this->status = PartInstanceStatus::IN_LAB;
        $this->currentLocationId = $locationId;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function pendingTransformation(?LocationIdValueObject $locationId): void
    {
        $this->assertCanReturn();
        $this->status = PartInstanceStatus::PENDING_TRANSFORMATION;
        $this->currentLocationId = $locationId;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function markTransformed(): void
    {
        if ($this->isInstalled()) {
            throw new InventoryDomainException('Part must be removed before being transformed.');
        }

        if ($this->status === PartInstanceStatus::TRANSFORMED) {
            throw new InventoryDomainException('Part has already been transformed.');
        }

        $this->status = PartInstanceStatus::TRANSFORMED;
        $this->currentLocationId = null;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function scrap(PartInstanceStatus $terminalStatus): void
    {
        if ($this->isInstalled()) {
            throw new InventoryDomainException('Part must be removed before being scrapped.');
        }

        if (!in_array($terminalStatus, [PartInstanceStatus::SCRAPPED, PartInstanceStatus::LOST, PartInstanceStatus::CONSUMED], true)) {
            throw new InventoryDomainException('Invalid terminal status for scrap.');
        }

        $this->status = $terminalStatus;
        $this->conditionInternal = PartCondition::SCRAPPED;
        $this->currentLocationId = null;
        $this->currentTerminalAssignmentId = null;
        $this->touch();
    }

    public function updateRevision(PartNumberRevisionIdValueObject $revisionId): void
    {
        $this->currentRevisionId = $revisionId;
        $this->touch();
    }

    public function assignCommercialCondition(CommercialCondition $condition): void
    {
        self::assertCommercialCondition($this->conditionInternal, $condition, $this->reconditionCount);
        $this->conditionCommercial = $condition;
        $this->touch();
    }

    public function updateMaxReconditionSnapshot(int $max): void
    {
        if ($max < 0) {
            throw new InventoryDomainException('Max recondition snapshot cannot be negative.');
        }

        $this->maxReconditionSnapshot = $max;
        $this->touch();
    }

    public function authorizeOverride(UserIdValueObject $actorId): void
    {
        $this->overrideGrantedBy = $actorId;
        $this->overrideGrantedAt = new DateTimeImmutable();
        $this->touch();
    }

    public function assertCanBeIntervened(?UserIdValueObject $approvedBy = null): void
    {
        if ($this->reconditionCount < $this->maxReconditionSnapshot) {
            return;
        }

        if ($approvedBy === null && $this->overrideGrantedBy === null) {
            throw RepairLimitReachedException::forPart((string) $this->id, $this->maxReconditionSnapshot);
        }
    }

    public function consumeOverride(): void
    {
        $this->overrideGrantedAt = null;
        $this->overrideGrantedBy = null;
        $this->touch();
    }

    private function assertCanReturn(): void
    {
        if ($this->isInstalled()) {
            throw new InventoryDomainException('Part must be removed before registering a return.');
        }

        if ($this->status->isTerminal()) {
            throw new InventoryDomainException('Part is in a terminal status.');
        }
    }

    private static function assertCommercialCondition(
        PartCondition $internal,
        CommercialCondition $commercial,
        int $reconditionCount,
    ): void {
        if ($commercial === CommercialCondition::NEW && ($reconditionCount > 0 || $internal !== PartCondition::NEW)) {
            throw new InventoryDomainException('A repaired or transformed part cannot be commercially new.');
        }
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
