<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class TerminalPartHistoryResponse
{
    /** @param list<PartInstallationResponse> $installations */
    public function __construct(
        public string $terminalAssignmentId,
        public int $fieldDays,
        public array $installations,
    ) {
    }
}
