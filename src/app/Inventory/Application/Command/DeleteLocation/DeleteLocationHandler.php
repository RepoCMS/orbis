<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\DeleteLocation;

use App\Inventory\Application\Exception\LocationHasStockException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Service\LocationStockSummaryResolver;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;

final readonly class DeleteLocationHandler
{
    public function __construct(
        private LocationRepositoryInterface $locationRepository,
        private LocationStockSummaryResolver $stockSummaryResolver,
    ) {
    }

    public function __invoke(DeleteLocationCommand $command): void
    {
        $id       = new LocationIdValueObject($command->id);
        $location = $this->locationRepository->findById($id)
            ?? throw LocationNotFoundException::withId($command->id);

        $summary = $this->stockSummaryResolver->resolve($id);

        if ($summary['serialized'] > 0 || $summary['nonserialized'] > 0 || $summary['pendingMovements']) {
            throw LocationHasStockException::cannotDelete(
                $summary['serialized'],
                $summary['nonserialized'],
                $summary['pendingMovements'],
            );
        }

        $location->delete();

        $this->locationRepository->save($location);
    }
}
