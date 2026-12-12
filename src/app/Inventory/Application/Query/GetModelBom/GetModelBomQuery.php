<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetModelBom;

final readonly class GetModelBomQuery
{
    public function __construct(
        public ?string $scopeType = null,
        public ?string $atmModelId = null,
        public ?string $modelFamily = null,
        public ?string $moduleType = null,
        public ?string $moduleNodeId = null,
        public ?string $positionCode = null,
        public ?string $asOf = null,
    ) {
    }
}
