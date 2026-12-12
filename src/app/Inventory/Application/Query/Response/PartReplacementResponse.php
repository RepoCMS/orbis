<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class PartReplacementResponse
{
    public function __construct(
        public PartInstanceResponse $part,
        public string $dueReason,
        public int $fieldDays,
    ) {
    }
}
