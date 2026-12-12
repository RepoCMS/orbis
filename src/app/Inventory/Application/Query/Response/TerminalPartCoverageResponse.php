<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class TerminalPartCoverageResponse
{
    /** @param list<TerminalBomPositionResponse> $positions */
    public function __construct(
        public string $terminalAssignmentId,
        public string $asOf,
        public int $expectedPositions,
        public int $registeredPositions,
        public int $missingPositions,
        public int $estimatedPositions,
        public bool $partialHistory,
        public array $positions,
    ) {
    }
}
