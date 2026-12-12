<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Enums\LocationType;

final readonly class LocationResponse
{
    public function __construct(
        public string $id,
        public string $name,
        public string $city,
        public string $cityName,
        public string $address,
        public string $type,
        public string $typeLabel,
        public ?string $employeeId,
        public int $serializedStockCount = 0,
        public int $nonserializedStockQuantity = 0,
        public bool $hasPendingMovements = false,
    ) {
    }

    public static function fromEntity(
        Location $location,
        ?string $cityName = null,
        int $serializedStockCount = 0,
        int $nonserializedStockQuantity = 0,
        bool $hasPendingMovements = false,
    ): self {
        $typeLabel = match ($location->type()) {
            LocationType::WAREHOUSE  => 'Almacén',
            LocationType::LABORATORY => 'Laboratorio',
            LocationType::BACKPACK   => 'Mochila',
            LocationType::CUSTODY    => 'Custodia',
        };

        return new self(
            id:        (string) $location->id(),
            name:      (string) $location->name(),
            city:      $location->city(),
            cityName:  $cityName ?? $location->city(),
            address:   $location->address(),
            type:       $location->type()->value,
            typeLabel:  $typeLabel,
            employeeId: $location->employeeId(),
            serializedStockCount: $serializedStockCount,
            nonserializedStockQuantity: $nonserializedStockQuantity,
            hasPendingMovements: $hasPendingMovements,
        );
    }

    public function totalStock(): int
    {
        return $this->serializedStockCount + $this->nonserializedStockQuantity;
    }

    public function hasStock(): bool
    {
        return $this->totalStock() > 0;
    }

    public function stockStatusLabel(): string
    {
        return $this->hasStock() ? 'Con stock' : 'Sin stock';
    }

    public function canDelete(): bool
    {
        return !$this->hasStock() && !$this->hasPendingMovements;
    }

    public function canRelocate(): bool
    {
        return $this->hasStock() && !$this->hasPendingMovements;
    }
}
