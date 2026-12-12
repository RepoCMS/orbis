<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterLandedCost;

use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Inventory\Domain\Enums\LandedCostType;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class RegisterLandedCostHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private LandedCostRepositoryInterface $landedCostRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(RegisterLandedCostCommand $command): LandedCost
    {
        $entryId = new EntryIdValueObject($command->entryId);

        if ($this->entryRepository->findById($entryId) === null) {
            throw EntryNotFoundException::withId($command->entryId);
        }

        $type = LandedCostType::tryFrom($command->type)
            ?? throw new \InvalidArgumentException(sprintf('Tipo de costo de importación inválido: "%s".', $command->type));

        $method = CostAllocationMethod::tryFrom($command->allocationMethod)
            ?? throw new \InvalidArgumentException(
                sprintf('Método de asignación inválido: "%s".', $command->allocationMethod),
            );

        $landedCost = LandedCost::create(
            id: new LandedCostIdValueObject($this->idGenerator->generate()),
            entryId: $entryId,
            type: $type,
            amount: $command->amount,
            currency: $command->currency,
            exchangeRate: $command->exchangeRate,
            allocationMethod: $method,
            documentReference: $command->documentReference,
            recoverableTax: $command->recoverableTax,
            notes: $command->notes,
        );

        $this->landedCostRepository->save($landedCost);

        return $landedCost;
    }
}
