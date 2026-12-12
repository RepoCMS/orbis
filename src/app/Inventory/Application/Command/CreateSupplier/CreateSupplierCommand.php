<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateSupplier;

final readonly class CreateSupplierCommand
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $country,
        public string $currency,
        public ?string $paymentTerms,
    ) {
    }
}
