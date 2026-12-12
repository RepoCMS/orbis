<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartInstance;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\DuplicatePartSerialException;
use App\Inventory\Application\Exception\DuplicateSourceStockException;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class RegisterPartInstanceHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(RegisterPartInstanceCommand $command): PartInstanceIdValueObject
    {
        $productId = new ProductIdValueObject($command->productId);
        if ($this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->productId);
        }

        $revisionId = new PartNumberRevisionIdValueObject($command->revisionId);
        $revision = $this->revisionRepository->findById($revisionId)
            ?? throw PartNumberRevisionNotFoundException::withId($command->revisionId);

        if ((string) $revision->productId() !== $command->productId) {
            throw new InvalidPartInputException('La revisión no pertenece al producto indicado.');
        }

        $serial = trim($command->serial);
        if ($this->partInstanceRepository->findBySerial($serial) !== null) {
            throw DuplicatePartSerialException::withSerial($serial);
        }

        $sourceStockId = null;
        if ($command->sourceSerializedStockId !== null) {
            $sourceStockId = new SerializedStockIdValueObject($command->sourceSerializedStockId);
            $stock = $this->serializedStockRepository->findById($sourceStockId);
            if ($stock === null) {
                throw new InvalidPartInputException('El stock serializado de origen no existe.');
            }

            if ((string) $stock->productId() !== $command->productId) {
                throw new InvalidPartInputException('El stock serializado no pertenece al producto indicado.');
            }

            if ($this->partInstanceRepository->findBySourceSerializedStock($sourceStockId) !== null) {
                throw DuplicateSourceStockException::withStockId($command->sourceSerializedStockId);
            }
        }

        $id = new PartInstanceIdValueObject($this->idGenerator->generate());

        $part = PartInstance::register(
            id: $id,
            productId: $productId,
            serial: $serial,
            currentRevisionId: $revisionId,
            conditionInternal: $this->condition($command->conditionInternal),
            conditionCommercial: $this->commercialCondition($command->conditionCommercial),
            sourceSerializedStockId: $sourceStockId,
            currentLocationId: $command->currentLocationId !== null
                ? new LocationIdValueObject($command->currentLocationId)
                : null,
            sourcePartInstanceId: $command->sourcePartInstanceId !== null
                ? new PartInstanceIdValueObject($command->sourcePartInstanceId)
                : null,
        );

        $this->transactionManager->begin();

        try {
            $this->partInstanceRepository->save($part);

            $this->eventRepository->save(PartLifecycleEvent::record(
                id: new PartLifecycleEventIdValueObject($this->idGenerator->generate()),
                partInstanceId: $id,
                partNumberRevisionId: $revisionId,
                eventType: PartLifecycleEventType::REGISTERED,
                fromStatus: null,
                toStatus: $part->status(),
                actorId: new UserIdValueObject($command->actorId),
            ));

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $id;
    }

    private function condition(string $value): PartCondition
    {
        try {
            return PartCondition::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('conditionInternal', $value);
        }
    }

    private function commercialCondition(string $value): CommercialCondition
    {
        try {
            return CommercialCondition::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('conditionCommercial', $value);
        }
    }
}
