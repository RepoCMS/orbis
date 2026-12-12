<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetCostLayer;

final readonly class GetCostLayerQuery
{
    public function __construct(
        public string $id,
    ) {
    }
}
