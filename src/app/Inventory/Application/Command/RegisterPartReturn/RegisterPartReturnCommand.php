<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartReturn;

final readonly class RegisterPartReturnCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $partInstanceId,
        public ?string $ticketId,
        public ?string $terminalAssignmentId,
        public string $reason,
        public ?string $diagnosis,
        public string $receivedBy,
        public ?string $receivedAt,
        public string $destination,
        public ?string $destinationLocationId,
        public array $evidenceIds,
    ) {
    }
}
