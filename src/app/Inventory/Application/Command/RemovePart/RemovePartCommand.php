<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RemovePart;

final readonly class RemovePartCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $partInstanceId,
        public ?string $installationId,
        public string $removedBy,
        public ?string $removedAt,
        public string $removalReason,
        public ?string $ticketId,
        public array $evidenceIds,
    ) {
    }
}
