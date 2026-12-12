<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Enums\PartReturnDestination;
use App\Inventory\Domain\Enums\PartReturnReason;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartReturnIdValueObject;
use DateTimeImmutable;

final class PartReturn
{
    private function __construct(
        private PartReturnIdValueObject $id,
        private PartInstanceIdValueObject $partInstanceId,
        private ?string $ticketId,
        private ?string $terminalAssignmentId,
        private PartReturnReason $reason,
        private ?string $diagnosis,
        private DateTimeImmutable $receivedAt,
        private UserIdValueObject $receivedBy,
        private PartReturnDestination $destination,
        private ?LocationIdValueObject $destinationLocationId,
        private array $evidenceIds,
    ) {
    }

    /** @param list<string> $evidenceIds */
    public static function register(
        PartReturnIdValueObject $id,
        PartInstanceIdValueObject $partInstanceId,
        PartReturnReason $reason,
        DateTimeImmutable $receivedAt,
        UserIdValueObject $receivedBy,
        PartReturnDestination $destination,
        ?LocationIdValueObject $destinationLocationId = null,
        ?string $ticketId = null,
        ?string $terminalAssignmentId = null,
        ?string $diagnosis = null,
        array $evidenceIds = [],
    ): self {
        if ($destination->requiresLocation() && $destinationLocationId === null) {
            throw new InventoryDomainException('Destination location is required for stock and lab returns.');
        }

        return new self(
            id: $id,
            partInstanceId: $partInstanceId,
            ticketId: $ticketId,
            terminalAssignmentId: $terminalAssignmentId,
            reason: $reason,
            diagnosis: $diagnosis,
            receivedAt: $receivedAt,
            receivedBy: $receivedBy,
            destination: $destination,
            destinationLocationId: $destinationLocationId,
            evidenceIds: $evidenceIds,
        );
    }

    public function id(): PartReturnIdValueObject
    {
        return $this->id;
    }

    public function partInstanceId(): PartInstanceIdValueObject
    {
        return $this->partInstanceId;
    }

    public function ticketId(): ?string
    {
        return $this->ticketId;
    }

    public function terminalAssignmentId(): ?string
    {
        return $this->terminalAssignmentId;
    }

    public function reason(): PartReturnReason
    {
        return $this->reason;
    }

    public function diagnosis(): ?string
    {
        return $this->diagnosis;
    }

    public function receivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function receivedBy(): UserIdValueObject
    {
        return $this->receivedBy;
    }

    public function destination(): PartReturnDestination
    {
        return $this->destination;
    }

    public function destinationLocationId(): ?LocationIdValueObject
    {
        return $this->destinationLocationId;
    }

    /** @return list<string> */
    public function evidenceIds(): array
    {
        return $this->evidenceIds;
    }
}
