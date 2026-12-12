<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartHistory;

final readonly class GetTerminalPartHistoryQuery
{
    public function __construct(
        public string $terminalAssignmentId,
    ) {
    }
}
