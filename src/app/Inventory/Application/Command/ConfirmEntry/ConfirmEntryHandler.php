<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\ConfirmEntry;

use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Application\Exception\SerializedStockAlreadyExistsException;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Entities\Movement;
use App\Inventory\Domain\Entities\NonserializedStock;
use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Enums\MovementType;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryItemRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryProcurementRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\MovementRepositoryInterface;
use App\Inventory\Domain\Repositories\NonserializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderItemRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\MovementIdValueObject;
use App\Inventory\Domain\ValueObjects\NonserializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class ConfirmEntryHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private EntryItemRepositoryInterface $entryItemRepository,
        private EntryProcurementRepositoryInterface $entryProcurementRepository,
        private CostLayerRepositoryInterface $costLayerRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private NonserializedStockRepositoryInterface $nonserializedStockRepository,
        private MovementRepositoryInterface $movementRepository,
        private PurchaseOrderItemRepositoryInterface $purchaseOrderItemRepository,
        private PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        private TransactionManagerInterface $transactionManager,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(ConfirmEntryCommand $command): void
    {
        $id    = new EntryIdValueObject($command->id);
        $entry = $this->entryRepository->findById($id)
            ?? throw EntryNotFoundException::withId($command->id);

        $items = $this->entryItemRepository->findByEntry($id);
        $entry->assertCanConfirm(count($items));

        $poItemsByItemId = $this->validateItems($entry, $items);
        $affectedPoIds   = $this->collectAffectedPurchaseOrderIds($poItemsByItemId);

        $this->transactionManager->begin();

        try {
            foreach ($items as $item) {
                $this->applyStockAndMovement($entry, $item);

                $poItem = $poItemsByItemId[(string) $item->id()] ?? null;

                if ($poItem !== null) {
                    $this->createCostLayer($entry, $item, $poItem);
                    $poItem->receive($item->quantity());
                    $this->purchaseOrderItemRepository->save($poItem);
                }
            }

            $entry->confirm(count($items));
            $this->entryRepository->save($entry);

            $this->refreshPurchaseOrderStatuses($affectedPoIds);

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();

            throw $e;
        }
    }

    /**
     * @param EntryItem[] $items
     *
     * @return array<string, PurchaseOrderItem>
     */
    private function validateItems(Entry $entry, array $items): array
    {
        $poItemsByItemId = [];

        foreach ($items as $item) {
            if ($item->isSerialized() && $item->serialNumber() !== null) {
                if ($this->serializedStockRepository->findBySerialNumber($item->serialNumber()) !== null) {
                    throw SerializedStockAlreadyExistsException::withSerial((string) $item->serialNumber());
                }
            }

            $poItemId = $item->purchaseOrderItemId();

            if ($poItemId === null) {
                if ($entry->sourceType()->requiresPurchaseOrder()) {
                    throw InvalidEntrySourceException::purchaseOrderItemRequired();
                }

                continue;
            }

            if (!$entry->sourceType()->requiresPurchaseOrder() && !$entry->isLegacyMigration()) {
                throw InvalidEntrySourceException::purchaseOrderItemNotAllowed();
            }

            $poItem = $this->purchaseOrderItemRepository->findById($poItemId)
                ?? throw PurchaseOrderNotReceivableException::missing((string) $poItemId);

            if (!$poItem->productId()->equals($item->productId())) {
                throw InvalidEntrySourceException::productMismatch();
            }

            if ($entry->sourceType()->requiresPurchaseOrder()) {
                if ($entry->purchaseOrderId() === null || !$poItem->purchaseOrderId()->equals($entry->purchaseOrderId())) {
                    throw InvalidEntrySourceException::purchaseOrderItemMismatch();
                }
            }

            $purchaseOrder = $this->purchaseOrderRepository->findById($poItem->purchaseOrderId())
                ?? throw PurchaseOrderNotReceivableException::missing((string) $poItem->purchaseOrderId());

            if ($purchaseOrder->isCancelled()) {
                throw PurchaseOrderNotReceivableException::cancelled($purchaseOrder->reference());
            }

            if (!$purchaseOrder->canReceive()) {
                throw PurchaseOrderNotReceivableException::notOpen($purchaseOrder->reference());
            }

            $poItemsByItemId[(string) $item->id()] = $poItem;
        }

        return $poItemsByItemId;
    }

    /**
     * @param array<string, PurchaseOrderItem> $poItemsByItemId
     *
     * @return PurchaseOrderIdValueObject[]
     */
    private function collectAffectedPurchaseOrderIds(array $poItemsByItemId): array
    {
        $ids = [];

        foreach ($poItemsByItemId as $poItem) {
            $ids[(string) $poItem->purchaseOrderId()] = $poItem->purchaseOrderId();
        }

        return $ids;
    }

    private function applyStockAndMovement(Entry $entry, EntryItem $item): void
    {
        if ($item->isSerialized()) {
            $serialNumber = $item->serialNumber();

            if ($serialNumber === null) {
                return;
            }

            $stock = SerializedStock::register(
                id:           new SerializedStockIdValueObject($this->idGenerator->generate()),
                productId:    $item->productId(),
                serialNumber: $serialNumber,
                locationId:   $item->locationId(),
            );
            $this->serializedStockRepository->save($stock);

            $movement = Movement::create(
                id:                    new MovementIdValueObject($this->idGenerator->generate()),
                productId:             $item->productId(),
                type:                  MovementType::ENTRY,
                sourceLocationId:      null,
                destinationLocationId: $item->locationId(),
                serializedStockId:     $stock->id(),
                quantity:              1,
                notes:                 'Entrada confirmada: ' . $entry->reference(),
                createdByUserId:       (string) $entry->createdBy(),
                sourceEntryItemId:     $item->id(),
            );
            $movement->complete();
            $this->movementRepository->save($movement);

            return;
        }

        $existing = $this->nonserializedStockRepository->findByProductAndLocation(
            $item->productId(),
            $item->locationId(),
        );

        if ($existing !== null && $existing->isAvailable()) {
            $existing->addStock($item->quantity());
            $this->nonserializedStockRepository->save($existing);
        } else {
            $newStock = NonserializedStock::initialize(
                id:              new NonserializedStockIdValueObject($this->idGenerator->generate()),
                productId:       $item->productId(),
                locationId:      $item->locationId(),
                initialQuantity: $item->quantity(),
            );
            $this->nonserializedStockRepository->save($newStock);
        }

        $movement = Movement::create(
            id:                    new MovementIdValueObject($this->idGenerator->generate()),
            productId:             $item->productId(),
            type:                  MovementType::ENTRY,
            sourceLocationId:      null,
            destinationLocationId: $item->locationId(),
            serializedStockId:     null,
            quantity:              $item->quantity(),
            notes:                 'Entrada confirmada: ' . $entry->reference(),
            createdByUserId:       (string) $entry->createdBy(),
            sourceEntryItemId:     $item->id(),
        );
        $movement->complete();
        $this->movementRepository->save($movement);
    }

    /**
     * @param PurchaseOrderIdValueObject[] $purchaseOrderIds
     */
    private function refreshPurchaseOrderStatuses(array $purchaseOrderIds): void
    {
        foreach ($purchaseOrderIds as $purchaseOrderId) {
            $purchaseOrder = $this->purchaseOrderRepository->findById($purchaseOrderId);

            if ($purchaseOrder === null || $purchaseOrder->isCancelled()) {
                continue;
            }

            $anyReceived = false;
            $allReceived = true;

            foreach ($this->purchaseOrderItemRepository->findByPurchaseOrder($purchaseOrderId) as $poItem) {
                if ($poItem->quantityReceived() > 0) {
                    $anyReceived = true;
                }

                if (!$poItem->isFullyReceived()) {
                    $allReceived = false;
                }
            }

            if ($allReceived) {
                $purchaseOrder->markCompleted();
            } elseif ($anyReceived) {
                $purchaseOrder->markPartial();
            }

            $this->purchaseOrderRepository->save($purchaseOrder);
        }
    }

    private function createCostLayer(Entry $entry, EntryItem $item, PurchaseOrderItem $poItem): void
    {
        $procurement = $entry->purchaseOrderId() !== null
            ? $this->entryProcurementRepository->findByEntryId($entry->id())
            : null;

        $currency = $procurement?->currency() ?? 'USD';
        $exchangeRate = $procurement?->exchangeRate() ?? '1';
        $receivedAt = $procurement?->receivedAt() ?? new \DateTimeImmutable();

        $costLayer = CostLayer::create(
            id: new CostLayerIdValueObject($this->idGenerator->generate()),
            entryId: $entry->id(),
            entryItemId: $item->id(),
            productId: $item->productId(),
            partInstanceId: null,
            receivedQuantity: $item->quantity(),
            unitCost: $poItem->unitPrice() ?? $item->unitCost() ?? '0.00',
            currency: $currency,
            exchangeRate: $exchangeRate,
            receivedAt: $receivedAt,
        );

        $this->costLayerRepository->save($costLayer);
    }
}
