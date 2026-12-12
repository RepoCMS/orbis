<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetLandedCostBreakdown;

final readonly class GetLandedCostBreakdownQuery
{
    public function __construct(
        public string $entryId,
    ) {
    }
}
