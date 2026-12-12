<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListSuppliers;

use App\Inventory\Application\Query\Response\SupplierResponse;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;

final readonly class ListSuppliersHandler
{
    public function __construct(
        private SupplierRepositoryInterface $supplierRepository,
    ) {
    }

    /** @return SupplierResponse[] */
    public function __invoke(ListSuppliersQuery $query): array
    {
        return array_map(
            static fn ($supplier) => SupplierResponse::fromEntity($supplier),
            $this->supplierRepository->findAll($query->active),
        );
    }
}
