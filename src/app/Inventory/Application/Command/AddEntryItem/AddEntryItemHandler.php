<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\AddEntryItem;

use App\Inventory\Application\Exception\DuplicateEntrySerialException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderItemNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Application\Exception\SerializedStockAlreadyExistsException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Inventory\Domain\Exceptions\InvalidEntryItemQuantityException;
use App\Inventory\Domain\Exceptions\InvalidEntrySerialException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\EntryItemRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderItemRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class AddEntryItemHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private EntryItemRepositoryInterface $entryItemRepository,
        private ProductRepositoryInterface $productRepository,
        private LocationRepositoryInterface $locationRepository,
        private PurchaseOrderItemRepositoryInterface $purchaseOrderItemRepository,
        private PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private TransactionManagerInterface $transactionManager,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    /** @return EntryItemIdValueObject[] */
    public function __invoke(AddEntryItemCommand $command): array
    {
        $entryId = new EntryIdValueObject($command->entryId);
        $entry   = $this->entryRepository->findById($entryId)
            ?? throw EntryNotFoundException::withId($command->entryId);

        if (!$entry->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" no está en borrador y no admite ítems.', $entry->reference())
            );
        }

        $poItemId      = $this->normalizePurchaseOrderItemId($command->purchaseOrderItemId);
        $serialNumbers = $this->normalizeSerialNumbers($command->serialNumber, $command->serialNumbers);
        $productId     = $this->resolveProductId($command->productId, $poItemId);
        $product       = $this->productRepository->findById($productId)
            ?? throw ProductNotFoundException::withId((string) $productId);
        $quantities    = $this->resolveQuantities($product, $serialNumbers, $command->quantity);

        $locationId = new LocationIdValueObject($command->locationId);
        $this->locationRepository->findById($locationId)
            ?? throw LocationNotFoundException::withId($command->locationId);

        $existingItems = $this->entryItemRepository->findByEntry($entryId);

        $this->validateSerials($serialNumbers, $existingItems);
        $this->validatePurchaseOrder($entry, $poItemId, $productId, array_sum($quantities), $existingItems);

        $itemIds = [];

        $this->transactionManager->begin();

        try {
            foreach ($quantities as $index => $quantity) {
                $itemId = new EntryItemIdValueObject($this->idGenerator->generate());

                $item = $serialNumbers === []
                    ? EntryItem::createNonserialized(
                        id:                  $itemId,
                        entryId:             $entryId,
                        productId:           $productId,
                        locationId:          $locationId,
                        quantity:            $quantity,
                        purchaseOrderItemId: $poItemId,
                        unitCost:            $command->unitCost,
                        condition:           $command->condition,
                        notes:               $command->notes,
                    )
                    : EntryItem::createSerialized(
                        id:                  $itemId,
                        entryId:             $entryId,
                        productId:           $productId,
                        locationId:          $locationId,
                        serialNumber:        new StockSerialNumberValueObject($serialNumbers[$index]),
                        purchaseOrderItemId: $poItemId,
                        unitCost:            $command->unitCost,
                        condition:           $command->condition,
                        notes:               $command->notes,
                    );

                $this->entryItemRepository->save($item);
                $itemIds[] = $item->id();
            }

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();

            throw $e;
        }

        return $itemIds;
    }

    /**
     * @param string[]|null $serialNumbers
     *
     * @return string[]
     */
    private function normalizeSerialNumbers(?string $serialNumber, ?array $serialNumbers): array
    {
        $raw = $serialNumbers ?? [];

        if ($raw === [] && $serialNumber !== null) {
            $raw = [$serialNumber];
        }

        $normalized = [];

        foreach ($raw as $value) {
            $serial = trim((string) $value);

            if ($serial === '') {
                continue;
            }

            if (in_array($serial, $normalized, true)) {
                throw InvalidEntrySerialException::duplicateInRequest($serial);
            }

            $normalized[] = $serial;
        }

        return $normalized;
    }

    /**
     * @param string[] $serialNumbers
     *
     * @return int[]
     */
    private function resolveQuantities(Product $product, array $serialNumbers, int $quantity): array
    {
        if ($product->isSerialized()) {
            if ($serialNumbers === []) {
                throw InvalidEntrySerialException::required();
            }

            return array_fill(0, count($serialNumbers), 1);
        }

        if ($serialNumbers !== []) {
            throw InvalidEntrySerialException::notAllowed();
        }

        if ($quantity <= 0) {
            throw InvalidEntryItemQuantityException::mustBePositive();
        }

        return [$quantity];
    }

    /**
     * @param string[]   $serialNumbers
     * @param EntryItem[] $existingItems
     */
    private function validateSerials(array $serialNumbers, array $existingItems): void
    {
        foreach ($serialNumbers as $serial) {
            $serialNumber = new StockSerialNumberValueObject($serial);

            if ($this->serializedStockRepository->findBySerialNumber($serialNumber) !== null) {
                throw SerializedStockAlreadyExistsException::withSerial($serial);
            }

            foreach ($existingItems as $existingItem) {
                if ($existingItem->serialNumber() !== null && (string) $existingItem->serialNumber() === $serial) {
                    throw DuplicateEntrySerialException::withSerial($serial);
                }
            }
        }
    }

    /**
     * @param EntryItem[] $existingItems
     */
    private function validatePurchaseOrder(
        Entry $entry,
        ?PurchaseOrderItemIdValueObject $poItemId,
        ProductIdValueObject $productId,
        int $requestedQuantity,
        array $existingItems,
    ): void {
        if ($poItemId === null) {
            if ($entry->sourceType()->requiresPurchaseOrder()) {
                throw InvalidEntrySourceException::purchaseOrderItemRequired();
            }

            return;
        }

        if (!$entry->sourceType()->requiresPurchaseOrder() && !$entry->isLegacyMigration()) {
            throw InvalidEntrySourceException::purchaseOrderItemNotAllowed();
        }

        $poItem = $this->purchaseOrderItemRepository->findById($poItemId)
            ?? throw PurchaseOrderItemNotFoundException::withId((string) $poItemId);

        if (!$poItem->productId()->equals($productId)) {
            throw InvalidEntrySourceException::productMismatch();
        }

        if ($entry->sourceType()->requiresPurchaseOrder()) {
            if ($entry->purchaseOrderId() === null || !$poItem->purchaseOrderId()->equals($entry->purchaseOrderId())) {
                throw InvalidEntrySourceException::purchaseOrderItemMismatch();
            }
        }

        $purchaseOrder = $this->purchaseOrderRepository->findById($poItem->purchaseOrderId())
            ?? throw PurchaseOrderNotFoundException::withId((string) $poItem->purchaseOrderId());

        if ($purchaseOrder->isCancelled()) {
            throw PurchaseOrderNotReceivableException::cancelled($purchaseOrder->reference());
        }

        if (!$purchaseOrder->canReceive()) {
            throw PurchaseOrderNotReceivableException::notOpen($purchaseOrder->reference());
        }

        $alreadyInDraft = 0;

        foreach ($existingItems as $existingItem) {
            if ($existingItem->purchaseOrderItemId() !== null && $existingItem->purchaseOrderItemId()->equals($poItemId)) {
                $alreadyInDraft += $existingItem->quantity();
            }
        }

        if ($alreadyInDraft + $requestedQuantity > $poItem->quantityPending()) {
            throw new InsufficientStockException(
                sprintf(
                    'La línea de OC solo tiene %d unidades pendientes y el borrador ya solicita %d.',
                    $poItem->quantityPending(),
                    $alreadyInDraft + $requestedQuantity,
                )
            );
        }
    }

    private function resolveProductId(string $productId, ?PurchaseOrderItemIdValueObject $poItemId): ProductIdValueObject
    {
        $normalized = trim($productId);

        if ($normalized !== '') {
            return new ProductIdValueObject($normalized);
        }

        if ($poItemId === null) {
            throw ProductNotFoundException::withId('');
        }

        $poItem = $this->purchaseOrderItemRepository->findById($poItemId)
            ?? throw PurchaseOrderItemNotFoundException::withId((string) $poItemId);

        return $poItem->productId();
    }

    private function normalizePurchaseOrderItemId(?string $purchaseOrderItemId): ?PurchaseOrderItemIdValueObject
    {
        if ($purchaseOrderItemId === null) {
            return null;
        }

        $normalized = trim($purchaseOrderItemId);

        if ($normalized === '') {
            return null;
        }

        return new PurchaseOrderItemIdValueObject($normalized);
    }
}
