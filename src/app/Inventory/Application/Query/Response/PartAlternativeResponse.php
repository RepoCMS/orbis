<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class PartAlternativeResponse
{
    public function __construct(
        public string $compatibilityId,
        public string $relation,
        public string $productId,
        public ?string $partNumber,
        public ?string $description,
        public ?string $revision,
        public ?string $notes,
    ) {
    }
}
