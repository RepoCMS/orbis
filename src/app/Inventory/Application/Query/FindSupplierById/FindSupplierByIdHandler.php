<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\FindSupplierById;

use App\Inventory\Application\Exception\SupplierNotFoundException;
use App\Inventory\Application\Query\Response\SupplierResponse;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;

final readonly class FindSupplierByIdHandler
{
    public function __construct(
        private SupplierRepositoryInterface $supplierRepository,
    ) {
    }

    public function __invoke(FindSupplierByIdQuery $query): SupplierResponse
    {
        $supplier = $this->supplierRepository->findById(
            new SupplierIdValueObject($query->supplierId),
        ) ?? throw SupplierNotFoundException::withId($query->supplierId);

        return SupplierResponse::fromEntity($supplier);
    }
}
