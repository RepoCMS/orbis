<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListMovements;

use App\Inventory\Application\Query\Response\MovementResponse;
use App\Inventory\Application\Service\LocationNameResolver;
use App\Inventory\Domain\Repositories\MovementRepositoryInterface;

final readonly class ListMovementsHandler
{
    public function __construct(
        private MovementRepositoryInterface $movementRepository,
        private LocationNameResolver $locationNameResolver,
    ) {
    }

    /** @return MovementResponse[] */
    public function __invoke(): array
    {
        return array_map(
            fn ($m) => MovementResponse::fromEntity(
                $m,
                $this->locationNameResolver->resolve($m->sourceLocationId()),
                $this->locationNameResolver->resolve($m->destinationLocationId()),
            ),
            $this->movementRepository->findAll(),
        );
    }
}
