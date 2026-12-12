<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartHistory;

use App\Inventory\Application\Query\Response\PartInstallationResponse;
use App\Inventory\Application\Query\Response\TerminalPartHistoryResponse;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;

final readonly class GetTerminalPartHistoryHandler
{
    public function __construct(
        private PartInstallationRepositoryInterface $installationRepository,
    ) {
    }

    public function __invoke(GetTerminalPartHistoryQuery $query): TerminalPartHistoryResponse
    {
        $installations = array_map(
            fn ($installation) => PartInstallationResponse::fromEntity($installation),
            $this->installationRepository->findByTerminalAssignment($query->terminalAssignmentId),
        );

        return new TerminalPartHistoryResponse(
            terminalAssignmentId: $query->terminalAssignmentId,
            fieldDays: array_sum(array_map(
                static fn (PartInstallationResponse $installation): int => $installation->fieldDays,
                $installations,
            )),
            installations: $installations,
        );
    }
}
