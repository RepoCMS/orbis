<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListSuppliers;

final readonly class ListSuppliersQuery
{
    public function __construct(
        public ?bool $active = null,
    ) {
    }
}
