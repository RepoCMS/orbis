<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class PartInstallationHistoryResponse
{
    /** @param list<PartInstallationResponse> $installations */
    public function __construct(
        public string $partInstanceId,
        public array $installations,
    ) {
    }
}
