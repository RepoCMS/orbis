<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\BackfillPartInstances;

final readonly class BackfillPartInstancesCommand
{
    public function __construct(
        public bool $dryRun = false,
        public int $limit = 100,
        public ?string $fromSerializedStockId = null,
    ) {
    }
}
