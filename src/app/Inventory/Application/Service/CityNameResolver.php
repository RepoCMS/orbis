<?php

declare(strict_types=1);

namespace App\Inventory\Application\Service;

use App\Location\Domain\Repositories\CityRepositoryInterface;
use App\Location\Domain\ValueObjects\CityIdValueObject;
use App\Shared\Exceptions\DomainException;

final readonly class CityNameResolver
{
    public function __construct(
        private CityRepositoryInterface $cityRepository,
    ) {
    }

    public function resolve(string $city): string
    {
        if ($city === '') {
            return '';
        }

        try {
            $cityId = new CityIdValueObject($city);
        } catch (DomainException) {
            return $city;
        }

        return $this->cityRepository->findById($cityId)?->name() ?? $city;
    }
}
