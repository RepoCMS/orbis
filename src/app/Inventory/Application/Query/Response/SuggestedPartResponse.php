<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class SuggestedPartResponse
{
    public function __construct(
        public string $productId,
        public ?string $partNumber,
        public ?string $description,
        public string $source,
        public string $role,
        public int $quantity,
        public int $availableQuantity,
        public ?string $notes,
    ) {
    }
}
