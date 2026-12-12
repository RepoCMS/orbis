<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\TransformPart;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Domain\Entities\Movement;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Entities\Transformation;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\MovementType;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Events\PartTransformed;
use App\Inventory\Domain\Events\RepairLimitReached;
use App\Inventory\Domain\Exceptions\RepairLimitReachedException;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\MovementRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\TransformationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\MovementIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Inventory\Domain\ValueObjects\TransformationIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class TransformPartHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private TransformationRepositoryInterface $transformationRepository,
        private MovementRepositoryInterface $movementRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private LocationRepositoryInterface $locationRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(TransformPartCommand $command): TransformationIdValueObject
    {
        $source = $this->resolveSource($command);
        $laboratoryId = new LocationIdValueObject($command->laboratoryId);
        $laboratory = $this->locationRepository->findById($laboratoryId);

        if ($laboratory === null || $laboratory->type() !== LocationType::LABORATORY) {
            throw new InvalidPartInputException('El laboratorio indicado no existe o no es de tipo laboratorio.');
        }

        $approvedBy = $command->approvedBy !== null ? new UserIdValueObject($command->approvedBy) : null;

        try {
            $source->assertCanBeIntervened($approvedBy);
        } catch (RepairLimitReachedException $e) {
            $this->eventPublisher->publish(new RepairLimitReached(
                partInstanceId: (string) $source->id(),
                reconditionCount: $source->reconditionCount(),
                maxReconditionSnapshot: $source->maxReconditionSnapshot(),
            ));
            throw $e;
        }

        $sourceStockId = $source->sourceSerializedStockId()
            ?? ($command->serializedStockId !== null ? new SerializedStockIdValueObject($command->serializedStockId) : null);

        if ($sourceStockId === null) {
            throw new InvalidPartInputException('La parte de origen no tiene stock serializado asociado.');
        }

        $sourceStock = $this->serializedStockRepository->findById($sourceStockId)
            ?? throw new InvalidPartInputException('El stock serializado de origen no existe.');

        $newSerial = new StockSerialNumberValueObject($command->newSerialNumber);
        if ($this->serializedStockRepository->findBySerialNumber($newSerial) !== null) {
            throw new InvalidPartInputException('El serial nuevo ya existe en el inventario.');
        }

        $targetProductId = $command->newProductId !== null
            ? new ProductIdValueObject($command->newProductId)
            : $source->productId();

        $targetRevisionId = (string) $targetProductId === (string) $source->productId()
            ? $source->currentRevisionId()
            : ($this->revisionRepository->findActiveByProduct($targetProductId)?->id()
                ?? throw PartNumberRevisionNotFoundException::forProduct((string) $targetProductId));

        $transformationId = new TransformationIdValueObject($this->idGenerator->generate());
        $targetPartId = new PartInstanceIdValueObject($this->idGenerator->generate());
        $targetStockId = new SerializedStockIdValueObject($this->idGenerator->generate());
        $exitMovementId = new MovementIdValueObject($this->idGenerator->generate());
        $entryMovementId = new MovementIdValueObject($this->idGenerator->generate());

        $targetPart = PartInstance::register(
            id: $targetPartId,
            productId: $targetProductId,
            serial: $command->newSerialNumber,
            currentRevisionId: $targetRevisionId,
            conditionInternal: PartCondition::TRANSFORMED,
            conditionCommercial: CommercialCondition::REFURBISHED,
            sourceSerializedStockId: $targetStockId,
            currentLocationId: $laboratoryId,
            sourcePartInstanceId: $source->id(),
            reconditionCount: $source->reconditionCount() + 1,
            maxReconditionSnapshot: $source->maxReconditionSnapshot(),
        );

        $targetStock = SerializedStock::register(
            id: $targetStockId,
            productId: $targetProductId,
            serialNumber: $newSerial,
            locationId: $laboratoryId,
        );

        $exitMovement = Movement::create(
            id: $exitMovementId,
            productId: $source->productId(),
            type: MovementType::EXIT,
            sourceLocationId: $sourceStock->locationId(),
            destinationLocationId: null,
            serializedStockId: $sourceStockId,
            quantity: 1,
            notes: $command->reason,
            createdByUserId: $command->performedById,
        );
        $exitMovement->complete();

        $entryMovement = Movement::create(
            id: $entryMovementId,
            productId: $targetProductId,
            type: MovementType::ENTRY,
            sourceLocationId: null,
            destinationLocationId: $laboratoryId,
            serializedStockId: $targetStockId,
            quantity: 1,
            notes: $command->reason,
            createdByUserId: $command->performedById,
        );
        $entryMovement->complete();

        $transformation = Transformation::recordPartTransformation(
            id: $transformationId,
            sourcePartInstanceId: $source->id(),
            targetPartInstanceId: $targetPartId,
            laboratoryId: $laboratoryId,
            performedById: new UserIdValueObject($command->performedById),
            originalProductId: $source->productId(),
            newProductId: $targetProductId,
            originalSerialNumber: new StockSerialNumberValueObject($source->serial()),
            newSerialNumber: $newSerial,
            sourceReconditionCount: $source->reconditionCount(),
            stockOutMovementId: (string) $exitMovementId,
            stockInMovementId: (string) $entryMovementId,
            reason: $command->reason,
            evidenceIds: $command->evidenceIds,
        );

        $this->transactionManager->begin();

        try {
            $fromStatus = $source->status();
            $source->markTransformed();
            if ($source->overrideGrantedBy() !== null) {
                $source->consumeOverride();
            }
            $this->partInstanceRepository->save($source);

            $this->partInstanceRepository->save($targetPart);
            $this->serializedStockRepository->save($targetStock);

            $sourceStock->markRemovedFromService();
            $this->serializedStockRepository->save($sourceStock);

            $this->movementRepository->save($exitMovement);
            $this->movementRepository->save($entryMovement);
            $this->transformationRepository->save($transformation);

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $source->id(),
                partNumberRevisionId: $source->currentRevisionId(),
                eventType: PartLifecycleEventType::TRANSFORMED,
                fromStatus: $fromStatus,
                toStatus: $source->status(),
                actorId: new UserIdValueObject($command->performedById),
                reason: $command->reason,
                evidenceIds: $command->evidenceIds,
                transformationId: (string) $transformationId,
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new PartTransformed(
            transformationId: (string) $transformationId,
            sourcePartInstanceId: (string) $source->id(),
            targetPartInstanceId: (string) $targetPartId,
            sourceSerializedStockId: (string) $sourceStockId,
            actorId: $command->performedById,
            reason: $command->reason,
        ));

        return $transformationId;
    }

    private function resolveSource(TransformPartCommand $command): PartInstance
    {
        if ($command->sourcePartInstanceId !== null) {
            return $this->partInstanceRepository->findById(
                new PartInstanceIdValueObject($command->sourcePartInstanceId),
            ) ?? throw PartInstanceNotFoundException::withId($command->sourcePartInstanceId);
        }

        if ($command->serializedStockId === null) {
            throw new InvalidPartInputException('Se requiere sourcePartInstanceId o serializedStockId.');
        }

        $part = $this->partInstanceRepository->findBySourceSerializedStock(
            new SerializedStockIdValueObject($command->serializedStockId),
        );

        return $part ?? throw new InvalidPartInputException('No existe una parte vinculada al stock serializado indicado.');
    }
}
