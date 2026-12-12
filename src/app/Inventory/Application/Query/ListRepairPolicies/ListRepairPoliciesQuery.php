<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListRepairPolicies;

final readonly class ListRepairPoliciesQuery
{
    public function __construct(
        public ?string $productId = null,
        public ?string $category = null,
    ) {
    }
}
