<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RelocateLocationStock;

final readonly class RelocateLocationStockCommand
{
    public function __construct(
        public string $sourceLocationId,
        public string $destinationLocationId,
    ) {
    }
}
