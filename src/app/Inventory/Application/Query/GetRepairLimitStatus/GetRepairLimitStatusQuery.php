<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetRepairLimitStatus;

final readonly class GetRepairLimitStatusQuery
{
    public function __construct(
        public string $partInstanceId,
    ) {
    }
}
