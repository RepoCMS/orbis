<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateSupplier;

use App\Inventory\Application\Exception\SupplierCodeAlreadyExistsException;
use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CreateSupplierHandler
{
    public function __construct(
        private SupplierRepositoryInterface $supplierRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(CreateSupplierCommand $command): Supplier
    {
        $code = strtoupper(trim($command->code));

        if ($this->supplierRepository->findByCode($code) !== null) {
            throw SupplierCodeAlreadyExistsException::withCode($code);
        }

        $supplier = Supplier::create(
            id: new SupplierIdValueObject($this->idGenerator->generate()),
            code: $code,
            name: $command->name,
            country: $command->country,
            currency: $command->currency,
            paymentTerms: $command->paymentTerms,
        );

        $this->supplierRepository->save($supplier);

        return $supplier;
    }
}
