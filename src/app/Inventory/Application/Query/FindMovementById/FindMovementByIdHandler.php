<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\FindMovementById;

use App\Inventory\Application\Query\Response\MovementResponse;
use App\Inventory\Application\Service\LocationNameResolver;
use App\Inventory\Domain\Repositories\MovementRepositoryInterface;
use App\Inventory\Domain\ValueObjects\MovementIdValueObject;

final readonly class FindMovementByIdHandler
{
    public function __construct(
        private MovementRepositoryInterface $movementRepository,
        private LocationNameResolver $locationNameResolver,
    ) {
    }

    public function __invoke(string $id): MovementResponse
    {
        $movement = $this->movementRepository->findById(new MovementIdValueObject($id));

        if ($movement === null) {
            throw new \RuntimeException(sprintf('Movimiento con ID "%s" no encontrado.', $id));
        }

        return MovementResponse::fromEntity(
            $movement,
            $this->locationNameResolver->resolve($movement->sourceLocationId()),
            $this->locationNameResolver->resolve($movement->destinationLocationId()),
        );
    }
}
