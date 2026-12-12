<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class PartNumberHistoryResponse
{
    /** @param list<PartNumberRevisionResponse> $revisions */
    public function __construct(
        public string $productId,
        public array $revisions,
    ) {
    }
}
