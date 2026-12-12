<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartCoverage;

final readonly class GetTerminalPartCoverageQuery
{
    public function __construct(
        public string $terminalAssignmentId,
        public ?string $asOf = null,
    ) {
    }
}
