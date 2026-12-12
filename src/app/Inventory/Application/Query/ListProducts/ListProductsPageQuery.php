<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListProducts;

final readonly class ListProductsPageQuery
{
    public function __construct(
        public ?string $search = null,
        public ?string $trackingType = null,
        public ?string $stock = null,
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }
}
