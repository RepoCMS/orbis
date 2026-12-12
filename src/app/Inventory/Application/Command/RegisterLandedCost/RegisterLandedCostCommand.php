<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterLandedCost;

final readonly class RegisterLandedCostCommand
{
    public function __construct(
        public string $entryId,
        public string $type,
        public string $amount,
        public string $currency,
        public string $exchangeRate,
        public string $allocationMethod,
        public ?string $documentReference = null,
        public bool $recoverableTax = false,
        public ?string $notes = null,
    ) {
    }
}
