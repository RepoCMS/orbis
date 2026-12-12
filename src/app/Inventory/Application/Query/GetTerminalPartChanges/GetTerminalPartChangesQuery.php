<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartChanges;

final readonly class GetTerminalPartChangesQuery
{
    public function __construct(
        public string $terminalAssignmentId,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $partInstanceId = null,
        public ?string $modulePath = null,
    ) {
    }
}
