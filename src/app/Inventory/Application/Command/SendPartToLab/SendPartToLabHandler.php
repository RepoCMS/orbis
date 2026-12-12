<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SendPartToLab;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Service\PartInstanceProvisioner;
use App\Inventory\Domain\Entities\Repair;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\RepairPriority;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class SendPartToLabHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private RepairRepositoryInterface $repairRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private LocationRepositoryInterface $locationRepository,
        private PartInstanceProvisioner $partInstanceProvisioner,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(SendPartToLabCommand $command): RepairIdValueObject
    {
        $part = $this->resolvePart($command);
        $laboratoryId = new LocationIdValueObject($command->laboratoryId);
        $laboratory = $this->locationRepository->findById($laboratoryId);

        if ($laboratory === null || $laboratory->type() !== LocationType::LABORATORY) {
            throw new InvalidPartInputException('El laboratorio indicado no existe o no es de tipo laboratorio.');
        }

        $repairId = new RepairIdValueObject($this->idGenerator->generate());

        $repair = Repair::openForPart(
            id: $repairId,
            partInstanceId: $part->id(),
            laboratoryId: $laboratoryId,
            assignedById: new UserIdValueObject($command->assignedById),
            notes: $command->notes,
            priority: $this->priority($command->priority),
            repairNumber: $part->reconditionCount() + 1,
        );

        $this->transactionManager->begin();

        try {
            $part->sendToLab($laboratoryId);
            $this->partInstanceRepository->save($part);
            $this->repairRepository->save($repair);

            $stock = $part->sourceSerializedStockId() !== null
                ? $this->serializedStockRepository->findById($part->sourceSerializedStockId())
                : null;
            if ($stock !== null) {
                $stock->markDamaged();
                $this->serializedStockRepository->save($stock);
            }

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $repairId;
    }

    private function resolvePart(SendPartToLabCommand $command): \App\Inventory\Domain\Entities\PartInstance
    {
        if ($command->partInstanceId !== null) {
            return $this->partInstanceRepository->findById(
                new PartInstanceIdValueObject($command->partInstanceId),
            ) ?? throw PartInstanceNotFoundException::withId($command->partInstanceId);
        }

        if ($command->serializedStockId === null) {
            throw new InvalidPartInputException('Se requiere partInstanceId o serializedStockId.');
        }

        $stock = $this->serializedStockRepository->findById(
            new SerializedStockIdValueObject($command->serializedStockId),
        ) ?? throw new InvalidPartInputException('No existe el stock serializado indicado.');

        return $this->partInstanceProvisioner->provisionFromSerializedStock($stock);
    }

    private function priority(?string $value): RepairPriority
    {
        if ($value === null) {
            return RepairPriority::NORMAL;
        }

        try {
            return RepairPriority::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('priority', $value);
        }
    }
}
