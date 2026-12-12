<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartCoverage;

use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomHandler;
use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomQuery;
use App\Inventory\Application\Query\Response\TerminalPartCoverageResponse;

final readonly class GetTerminalPartCoverageHandler
{
    public function __construct(private GetTerminalBomHandler $terminalBomHandler)
    {
    }

    public function __invoke(GetTerminalPartCoverageQuery $query): TerminalPartCoverageResponse
    {
        $bom = ($this->terminalBomHandler)(new GetTerminalBomQuery(
            terminalAssignmentId: $query->terminalAssignmentId,
            asOf: $query->asOf,
        ));

        $registered = 0;
        $missing = 0;
        $estimated = 0;

        foreach ($bom->positions as $position) {
            match ($position->status) {
                'registered' => ++$registered,
                'estimated' => ++$estimated,
                default => ++$missing,
            };
        }

        return new TerminalPartCoverageResponse(
            terminalAssignmentId: $bom->terminalAssignmentId,
            asOf: $bom->asOf,
            expectedPositions: count($bom->positions),
            registeredPositions: $registered,
            missingPositions: $missing,
            estimatedPositions: $estimated,
            partialHistory: $bom->partialHistory,
            positions: $bom->positions,
        );
    }
}
