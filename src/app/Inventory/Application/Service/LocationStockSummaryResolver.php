<?php

declare(strict_types=1);

namespace App\Inventory\Application\Service;

use App\Inventory\Domain\Repositories\MovementRepositoryInterface;
use App\Inventory\Domain\Repositories\NonserializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;

final readonly class LocationStockSummaryResolver
{
    public function __construct(
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private NonserializedStockRepositoryInterface $nonserializedStockRepository,
        private MovementRepositoryInterface $movementRepository,
    ) {
    }

    /** @return array{serialized: int, nonserialized: int, pendingMovements: bool} */
    public function resolve(LocationIdValueObject $locationId): array
    {
        $serialized = count($this->serializedStockRepository->findByLocation($locationId));

        $nonserialized = 0;
        foreach ($this->nonserializedStockRepository->findByLocation($locationId) as $stock) {
            $nonserialized += $stock->quantity();
        }

        return [
            'serialized'      => $serialized,
            'nonserialized'   => $nonserialized,
            'pendingMovements' => $this->movementRepository->hasPendingByLocation($locationId),
        ];
    }
}
