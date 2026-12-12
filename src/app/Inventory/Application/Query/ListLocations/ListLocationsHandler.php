<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListLocations;

use App\Inventory\Application\Query\Response\LocationResponse;
use App\Inventory\Application\Service\CityNameResolver;
use App\Inventory\Application\Service\LocationStockSummaryResolver;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;

final readonly class ListLocationsHandler
{
    public function __construct(
        private LocationRepositoryInterface $locationRepository,
        private CityNameResolver $cityNameResolver,
        private LocationStockSummaryResolver $stockSummaryResolver,
    ) {
    }

    /** @return LocationResponse[] */
    public function __invoke(): array
    {
        return array_map(
            function ($location): LocationResponse {
                $summary = $this->stockSummaryResolver->resolve($location->id());

                return LocationResponse::fromEntity(
                    $location,
                    $this->cityNameResolver->resolve($location->city()),
                    $summary['serialized'],
                    $summary['nonserialized'],
                    $summary['pendingMovements'],
                );
            },
            $this->locationRepository->findAll(),
        );
    }
}
