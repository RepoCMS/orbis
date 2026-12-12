<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartRepairHistory;

final readonly class GetPartRepairHistoryQuery
{
    public function __construct(
        public string $partInstanceId,
    ) {
    }
}
