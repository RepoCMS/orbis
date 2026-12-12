<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetSuggestedPartsForRepair;

final readonly class GetSuggestedPartsForRepairQuery
{
    public function __construct(
        public ?string $repairId = null,
        public ?string $partInstanceId = null,
        public ?string $diagnosisCode = null,
        public ?string $moduleType = null,
    ) {
    }
}
