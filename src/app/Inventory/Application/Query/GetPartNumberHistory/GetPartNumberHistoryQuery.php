<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartNumberHistory;

final readonly class GetPartNumberHistoryQuery
{
    public function __construct(
        public string $productId,
    ) {
    }
}
