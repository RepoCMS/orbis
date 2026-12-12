<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateSupplier;

final readonly class UpdateSupplierCommand
{
    public function __construct(
        public string $supplierId,
        public string $name,
        public ?string $country,
        public string $currency,
        public ?string $paymentTerms,
        public ?bool $active,
    ) {
    }
}
