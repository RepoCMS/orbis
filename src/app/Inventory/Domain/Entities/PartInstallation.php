<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use DateTimeImmutable;

final class PartInstallation
{
    private function __construct(
        private PartInstallationIdValueObject $id,
        private ?PartInstanceIdValueObject $partInstanceId,
        private string $terminalAssignmentId,
        private ?string $moduleNodeId,
        private string $modulePath,
        private ?string $positionCode,
        private ?PartNumberRevisionIdValueObject $partNumberRevisionId,
        private ?string $partNumberSnapshot,
        private ?string $partSerialSnapshot,
        private PartInstallationSource $source,
        private PartInstallationStatus $status,
        private DateTimeImmutable $installedAt,
        private UserIdValueObject $installedBy,
        private ?string $ticketId,
        private ?DateTimeImmutable $removedAt,
        private ?UserIdValueObject $removedBy,
        private ?string $removalReason,
        private array $evidenceIds,
    ) {
    }

    /** @param list<string> $evidenceIds */
    public static function open(
        PartInstallationIdValueObject $id,
        ?PartInstanceIdValueObject $partInstanceId,
        string $terminalAssignmentId,
        ?string $moduleNodeId,
        string $modulePath,
        ?string $positionCode,
        ?PartNumberRevisionIdValueObject $partNumberRevisionId,
        ?string $partNumberSnapshot,
        ?string $partSerialSnapshot,
        PartInstallationSource $source,
        PartInstallationStatus $status,
        UserIdValueObject $installedBy,
        DateTimeImmutable $installedAt,
        ?string $ticketId = null,
        array $evidenceIds = [],
    ): self {
        $terminalAssignmentId = trim($terminalAssignmentId);
        $modulePath = trim($modulePath);

        if ($terminalAssignmentId === '') {
            throw new InventoryDomainException('Terminal assignment ID is required.');
        }

        if ($modulePath === '') {
            throw new InventoryDomainException('Module path is required.');
        }

        if ($partInstanceId === null && (trim((string) $partNumberSnapshot) === '' || trim((string) $partSerialSnapshot) === '')) {
            throw new InventoryDomainException('Unknown outgoing parts require part number and serial snapshots.');
        }

        return new self(
            id: $id,
            partInstanceId: $partInstanceId,
            terminalAssignmentId: $terminalAssignmentId,
            moduleNodeId: $moduleNodeId,
            modulePath: $modulePath,
            positionCode: $positionCode,
            partNumberRevisionId: $partNumberRevisionId,
            partNumberSnapshot: $partNumberSnapshot,
            partSerialSnapshot: $partSerialSnapshot,
            source: $source,
            status: $status,
            installedAt: $installedAt,
            installedBy: $installedBy,
            ticketId: $ticketId,
            removedAt: null,
            removedBy: null,
            removalReason: null,
            evidenceIds: $evidenceIds,
        );
    }

    public function id(): PartInstallationIdValueObject
    {
        return $this->id;
    }

    public function partInstanceId(): ?PartInstanceIdValueObject
    {
        return $this->partInstanceId;
    }

    public function terminalAssignmentId(): string
    {
        return $this->terminalAssignmentId;
    }

    public function moduleNodeId(): ?string
    {
        return $this->moduleNodeId;
    }

    public function modulePath(): string
    {
        return $this->modulePath;
    }

    public function positionCode(): ?string
    {
        return $this->positionCode;
    }

    public function partNumberRevisionId(): ?PartNumberRevisionIdValueObject
    {
        return $this->partNumberRevisionId;
    }

    public function partNumberSnapshot(): ?string
    {
        return $this->partNumberSnapshot;
    }

    public function partSerialSnapshot(): ?string
    {
        return $this->partSerialSnapshot;
    }

    public function source(): PartInstallationSource
    {
        return $this->source;
    }

    public function status(): PartInstallationStatus
    {
        return $this->status;
    }

    public function installedAt(): DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function installedBy(): UserIdValueObject
    {
        return $this->installedBy;
    }

    public function ticketId(): ?string
    {
        return $this->ticketId;
    }

    public function removedAt(): ?DateTimeImmutable
    {
        return $this->removedAt;
    }

    public function removedBy(): ?UserIdValueObject
    {
        return $this->removedBy;
    }

    public function removalReason(): ?string
    {
        return $this->removalReason;
    }

    /** @return list<string> */
    public function evidenceIds(): array
    {
        return $this->evidenceIds;
    }

    public function isActive(): bool
    {
        return $this->removedAt === null;
    }

    public function close(
        UserIdValueObject $removedBy,
        DateTimeImmutable $removedAt,
        string $removalReason,
        ?string $ticketId = null,
        array $evidenceIds = [],
    ): void {
        if (!$this->isActive()) {
            throw new InventoryDomainException('Installation is already closed.');
        }

        $removalReason = trim($removalReason);
        if ($removalReason === '') {
            throw new InventoryDomainException('Removal reason is required.');
        }

        $this->removedAt = $removedAt;
        $this->removedBy = $removedBy;
        $this->removalReason = $removalReason;
        if ($ticketId !== null) {
            $this->ticketId = $ticketId;
        }
        $this->evidenceIds = array_values($evidenceIds);
    }
}
