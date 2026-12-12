<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartInstance;

final readonly class RegisterPartInstanceCommand
{
    public function __construct(
        public string $productId,
        public string $serial,
        public string $revisionId,
        public string $conditionInternal,
        public string $conditionCommercial,
        public ?string $sourceSerializedStockId,
        public ?string $currentLocationId,
        public ?string $sourcePartInstanceId,
        public string $actorId,
    ) {
    }
}
