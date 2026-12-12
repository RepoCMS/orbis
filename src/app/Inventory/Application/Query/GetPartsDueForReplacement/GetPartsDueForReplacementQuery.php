<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartsDueForReplacement;

final readonly class GetPartsDueForReplacementQuery
{
    public function __construct(
        public int $limit = 100,
        public ?int $minFieldDays = null,
        public ?string $asOf = null,
    ) {
    }
}
