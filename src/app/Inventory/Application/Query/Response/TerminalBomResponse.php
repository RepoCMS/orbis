<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class TerminalBomResponse
{
    /** @param list<TerminalBomPositionResponse> $positions */
    public function __construct(
        public string $terminalAssignmentId,
        public string $asOf,
        public bool $partialHistory,
        public array $positions,
    ) {
    }
}
