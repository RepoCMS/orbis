<?php

declare(strict_types=1);

namespace App\Inventory\Application\Service;

use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;

final readonly class LocationNameResolver
{
    public function __construct(
        private LocationRepositoryInterface $locationRepository,
    ) {
    }

    public function resolve(?LocationIdValueObject $locationId): ?string
    {
        if ($locationId === null) {
            return null;
        }

        $location = $this->locationRepository->findById($locationId);

        return $location !== null ? (string) $location->name() : null;
    }
}
