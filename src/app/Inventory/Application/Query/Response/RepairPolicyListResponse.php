<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class RepairPolicyListResponse
{
    /** @param list<RepairPolicyResponse> $policies */
    public function __construct(
        public array $policies,
    ) {
    }
}
