<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartAlternatives;

final readonly class GetPartAlternativesQuery
{
    public function __construct(public string $partInstanceId)
    {
    }
}
