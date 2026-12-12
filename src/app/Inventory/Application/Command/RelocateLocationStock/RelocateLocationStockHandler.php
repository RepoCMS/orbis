<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RelocateLocationStock;

use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Service\LocationStockSummaryResolver;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\NonserializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;

final readonly class RelocateLocationStockHandler
{
    public function __construct(
        private LocationRepositoryInterface $locationRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private NonserializedStockRepositoryInterface $nonserializedStockRepository,
        private LocationStockSummaryResolver $stockSummaryResolver,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(RelocateLocationStockCommand $command): void
    {
        $sourceId      = new LocationIdValueObject($command->sourceLocationId);
        $destinationId = new LocationIdValueObject($command->destinationLocationId);

        if ($sourceId->equals($destinationId)) {
            throw new InventoryDomainException('La ubicación de destino debe ser diferente a la de origen.');
        }

        $source = $this->locationRepository->findById($sourceId)
            ?? throw LocationNotFoundException::withId($command->sourceLocationId);

        $destination = $this->locationRepository->findById($destinationId)
            ?? throw LocationNotFoundException::withId($command->destinationLocationId);

        $summary = $this->stockSummaryResolver->resolve($sourceId);

        if ($summary['pendingMovements']) {
            throw new InventoryDomainException(
                'No se puede reubicar el stock porque la ubicación tiene movimientos pendientes.',
            );
        }

        if (!$summary['serialized'] && !$summary['nonserialized']) {
            throw new InventoryDomainException('La ubicación no tiene stock para reubicar.');
        }

        $serializedStocks    = $this->serializedStockRepository->findByLocation($sourceId);
        $nonserializedStocks = $this->nonserializedStockRepository->findByLocation($sourceId);

        $this->transactionManager->begin();

        try {
            foreach ($serializedStocks as $stock) {
                $stock->relocateTo($destinationId);
                $this->serializedStockRepository->save($stock);
            }

            foreach ($nonserializedStocks as $stock) {
                $destinationStock = $this->nonserializedStockRepository->findByProductAndLocationAndStatus(
                    $stock->productId(),
                    $destinationId,
                    $stock->status(),
                );

                if ($destinationStock !== null && !$destinationStock->id()->equals($stock->id())) {
                    $destinationStock->addStock($stock->quantity());
                    $this->nonserializedStockRepository->save($destinationStock);
                    $this->nonserializedStockRepository->remove($stock);

                    continue;
                }

                $stock->relocateTo($destinationId);
                $this->nonserializedStockRepository->save($stock);
            }

            $source->delete();
            $this->locationRepository->save($source);

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();

            if ($e instanceof DomainException) {
                throw $e;
            }

            throw new ApplicationException('Error al reubicar el stock de la ubicación.', 0, $e);
        }
    }
}
