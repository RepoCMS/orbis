<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class LandedCostBreakdownResponse
{
    /**
     * @param LandedCostResponse[] $landedCosts
     * @param CostLayerResponse[]  $layers
     */
    public function __construct(
        public string $entryId,
        public array $landedCosts,
        public array $layers,
    ) {
    }
}
