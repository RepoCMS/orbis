<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterTerminalPartBaseline;

final readonly class RegisterTerminalPartBaselineCommand
{
    /** @param list<TerminalBaselineItem> $items */
    public function __construct(
        public string $terminalAssignmentId,
        public string $actorId,
        public array $items,
    ) {
    }
}
