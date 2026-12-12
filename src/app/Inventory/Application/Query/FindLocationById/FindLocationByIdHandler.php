<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\FindLocationById;

use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Query\Response\LocationResponse;
use App\Inventory\Application\Service\CityNameResolver;
use App\Inventory\Application\Service\LocationStockSummaryResolver;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;

final readonly class FindLocationByIdHandler
{
    public function __construct(
        private LocationRepositoryInterface $locationRepository,
        private CityNameResolver $cityNameResolver,
        private LocationStockSummaryResolver $stockSummaryResolver,
    ) {
    }

    public function __invoke(string $id): LocationResponse
    {
        $location = $this->locationRepository->findById(new LocationIdValueObject($id))
            ?? throw LocationNotFoundException::withId($id);

        $summary = $this->stockSummaryResolver->resolve($location->id());

        return LocationResponse::fromEntity(
            $location,
            $this->cityNameResolver->resolve($location->city()),
            $summary['serialized'],
            $summary['nonserialized'],
            $summary['pendingMovements'],
        );
    }
}
