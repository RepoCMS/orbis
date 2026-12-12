<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\FindSupplierById;

final readonly class FindSupplierByIdQuery
{
    public function __construct(
        public string $supplierId,
    ) {
    }
}
