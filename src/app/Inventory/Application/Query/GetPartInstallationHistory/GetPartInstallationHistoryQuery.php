<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartInstallationHistory;

final readonly class GetPartInstallationHistoryQuery
{
    public function __construct(
        public string $partInstanceId,
    ) {
    }
}
