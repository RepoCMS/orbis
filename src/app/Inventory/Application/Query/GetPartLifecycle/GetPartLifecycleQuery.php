<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartLifecycle;

final readonly class GetPartLifecycleQuery
{
    public function __construct(
        public string $partInstanceId,
        public bool $commercialOnly = false,
    ) {
    }
}
