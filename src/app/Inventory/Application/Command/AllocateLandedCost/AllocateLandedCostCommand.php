<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\AllocateLandedCost;

final readonly class AllocateLandedCostCommand
{
    public function __construct(
        public string $landedCostId,
        public ?string $method = null,
    ) {
    }
}
