<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class ModelBomResponse
{
    /** @param list<ModelBomLineResponse> $lines */
    public function __construct(
        public string $asOf,
        public array $lines,
    ) {
    }
}
