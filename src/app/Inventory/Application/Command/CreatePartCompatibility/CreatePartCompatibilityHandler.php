<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreatePartCompatibility;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\PartCompatibility;
use App\Inventory\Domain\Enums\PartCompatibilityRelation;
use App\Inventory\Domain\Repositories\PartCompatibilityRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CreatePartCompatibilityHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private PartCompatibilityRepositoryInterface $compatibilityRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(CreatePartCompatibilityCommand $command): PartCompatibilityIdValueObject
    {
        $partProductId = new ProductIdValueObject($command->partProductId);
        $compatibleProductId = new ProductIdValueObject($command->compatibleProductId);

        if ($this->productRepository->findById($partProductId) === null) {
            throw ProductNotFoundException::withId($command->partProductId);
        }

        if ($this->productRepository->findById($compatibleProductId) === null) {
            throw ProductNotFoundException::withId($command->compatibleProductId);
        }

        $relation = $this->relation($command->relation);

        $compatibility = PartCompatibility::register(
            id: new PartCompatibilityIdValueObject($this->idGenerator->generate()),
            partProductId: $partProductId,
            compatibleProductId: $compatibleProductId,
            relation: $relation,
            notes: $command->notes,
        );

        $this->compatibilityRepository->save($compatibility);

        return $compatibility->id();
    }

    private function relation(string $value): PartCompatibilityRelation
    {
        try {
            return PartCompatibilityRelation::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('relation', $value);
        }
    }
}
