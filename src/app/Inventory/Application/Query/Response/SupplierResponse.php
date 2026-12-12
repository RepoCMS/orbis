<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\Supplier;

final readonly class SupplierResponse
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public ?string $country,
        public string $currency,
        public ?string $paymentTerms,
        public bool $active,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(Supplier $supplier): self
    {
        return new self(
            id: (string) $supplier->id(),
            code: $supplier->code(),
            name: $supplier->name(),
            country: $supplier->country(),
            currency: $supplier->currency(),
            paymentTerms: $supplier->paymentTerms(),
            active: $supplier->isActive(),
            createdAt: $supplier->createdAt()->format('Y-m-d H:i:s'),
            updatedAt: $supplier->updatedAt()->format('Y-m-d H:i:s'),
        );
    }
}
