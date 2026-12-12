<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\MarkRepairUnrepairable;

use App\Inventory\Application\Exception\RepairNotFoundException;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;

final readonly class MarkRepairUnrepairableHandler
{
    public function __construct(
        private RepairRepositoryInterface $repairRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private PartInstanceRepositoryInterface $partInstanceRepository,
    ) {
    }

    public function __invoke(MarkRepairUnrepairableCommand $command): void
    {
        $id     = new RepairIdValueObject($command->id);
        $repair = $this->repairRepository->findById($id)
            ?? throw RepairNotFoundException::withId($command->id);

        $repair->markUnrepairable($command->notes);
        $this->repairRepository->save($repair);

        $stockId = $repair->serializedStockId();

        if ($repair->partInstanceId() !== null) {
            $part = $this->partInstanceRepository->findById($repair->partInstanceId());
            if ($part !== null) {
                $stockId = $part->sourceSerializedStockId();
            }
        }

        if ($stockId === null) {
            return;
        }

        $stock = $this->serializedStockRepository->findById($stockId);
        if ($stock !== null) {
            $stock->decommission();
            $this->serializedStockRepository->save($stock);
        }
    }
}
