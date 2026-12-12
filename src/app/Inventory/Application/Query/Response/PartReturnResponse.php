<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartReturn;

final readonly class PartReturnResponse
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $id,
        public string $partInstanceId,
        public ?string $ticketId,
        public ?string $terminalAssignmentId,
        public string $reason,
        public ?string $diagnosis,
        public string $receivedAt,
        public string $receivedBy,
        public string $destination,
        public ?string $destinationLocationId,
        public array $evidenceIds,
    ) {
    }

    public static function fromEntity(PartReturn $return): self
    {
        return new self(
            id:                    (string) $return->id(),
            partInstanceId:        (string) $return->partInstanceId(),
            ticketId:              $return->ticketId(),
            terminalAssignmentId:  $return->terminalAssignmentId(),
            reason:                $return->reason()->value,
            diagnosis:             $return->diagnosis(),
            receivedAt:            $return->receivedAt()->format('Y-m-d H:i:s'),
            receivedBy:            (string) $return->receivedBy(),
            destination:           $return->destination()->value,
            destinationLocationId: $return->destinationLocationId() !== null ? (string) $return->destinationLocationId() : null,
            evidenceIds:           $return->evidenceIds(),
        );
    }
}
