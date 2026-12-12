<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CompleteRepair;

final readonly class CompleteRepairCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $id,
        public ?string $completionNotes,
        public ?string $diagnosis = null,
        public ?string $actions = null,
        public ?string $tests = null,
        public string $result = 'repaired',
        public ?string $cost = null,
        public ?string $approvedBy = null,
        public array $evidenceIds = [],
        public ?string $actorId = null,
    ) {
    }
}
