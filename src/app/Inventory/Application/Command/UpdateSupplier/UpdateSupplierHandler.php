<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateSupplier;

use App\Inventory\Application\Exception\SupplierNotFoundException;
use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;

final readonly class UpdateSupplierHandler
{
    public function __construct(
        private SupplierRepositoryInterface $supplierRepository,
    ) {
    }

    public function __invoke(UpdateSupplierCommand $command): Supplier
    {
        $supplier = $this->supplierRepository->findById(
            new SupplierIdValueObject($command->supplierId),
        ) ?? throw SupplierNotFoundException::withId($command->supplierId);

        $supplier->update(
            name: $command->name,
            country: $command->country,
            currency: $command->currency,
            paymentTerms: $command->paymentTerms,
        );

        if ($command->active === true) {
            $supplier->activate();
        } elseif ($command->active === false) {
            $supplier->deactivate();
        }

        $this->supplierRepository->save($supplier);

        return $supplier;
    }
}
