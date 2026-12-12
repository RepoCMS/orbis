<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartTraceability;

final readonly class GetPartTraceabilityQuery
{
    public function __construct(
        public string $partInstanceId,
    ) {
    }
}
