<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateModelBomLine;

final readonly class CreateModelBomLineCommand
{
    public function __construct(
        public string $scopeType,
        public string $partProductId,
        public int $quantity,
        public string $effectiveFrom,
        public string $source,
        public string $actorId,
        public ?string $sourceVersion = null,
        public ?string $atmModelId = null,
        public ?string $modelFamily = null,
        public ?string $moduleType = null,
        public ?string $moduleNodeId = null,
        public ?string $modulePath = null,
        public ?string $positionCode = null,
        public ?string $partLabel = null,
        public bool $optional = false,
        public bool $consumable = false,
        public ?string $effectiveTo = null,
        public ?int $sourcePage = null,
    ) {
    }
}
