<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\AddEntryItem\AddEntryItemCommand;
use App\Inventory\Application\Command\AddEntryItem\AddEntryItemHandler;
use App\Inventory\Application\Exception\DuplicateEntrySerialException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Exception\SerializedStockAlreadyExistsException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Enums\EntryItemCondition;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\ProductTrackingType;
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
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class AddEntryItemHandlerTest extends TestCase
{
    private const ENTRY_ID    = '01HZ0000000000000000000001';
    private const PRODUCT_ID  = '01HZ0000000000000000000002';
    private const LOCATION_ID = '01HZ0000000000000000000003';
    private const CREATED_BY  = '01HZ0000000000000000000004';
    private const ITEM_ID     = '01HZ0000000000000000000005';
    private const ITEM_ID_2   = '01HZ0000000000000000000006';
    private const PO_ID       = '01HZ0000000000000000000007';
    private const PO_ITEM_ID  = '01HZ0000000000000000000008';

    public function testAddsNonSerializedItemSuccessfully(): void
    {
        $entry   = $this->makeEntry();
        $product = $this->makeProduct(ProductTrackingType::NON_SERIALIZED);

        $entryItemRepo = $this->createMock(EntryItemRepositoryInterface::class);
        $entryItemRepo->method('findByEntry')->willReturn([]);
        $entryItemRepo->expects($this->once())->method('save')->with($this->isInstanceOf(EntryItem::class));

        $handler = $this->makeHandler(
            entry: $entry,
            product: $product,
            entryItemRepo: $entryItemRepo,
            idGenerator: $this->idGenerator(self::ITEM_ID),
        );

        $ids = ($handler)($this->command(quantity: 10));

        self::assertCount(1, $ids);
        self::assertSame(self::ITEM_ID, (string) $ids[0]);
    }

    public function testAddsMultipleSerializedItems(): void
    {
        $entry   = $this->makeEntry();
        $product = $this->makeProduct(ProductTrackingType::SERIALIZED);

        $saved = [];
        $entryItemRepo = $this->createMock(EntryItemRepositoryInterface::class);
        $entryItemRepo->method('findByEntry')->willReturn([]);
        $entryItemRepo->expects($this->exactly(2))
            ->method('save')
            ->willReturnCallback(function (EntryItem $item) use (&$saved): void {
                $saved[] = $item;
            });

        $serializedRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $serializedRepo->method('findBySerialNumber')->willReturn(null);

        $handler = $this->makeHandler(
            entry: $entry,
            product: $product,
            entryItemRepo: $entryItemRepo,
            serializedRepo: $serializedRepo,
            idGenerator: $this->idGenerator(self::ITEM_ID, self::ITEM_ID_2),
        );

        $ids = ($handler)(new AddEntryItemCommand(
            entryId: self::ENTRY_ID,
            productId: self::PRODUCT_ID,
            locationId: self::LOCATION_ID,
            serialNumber: null,
            serialNumbers: ['SN-001', 'SN-002'],
            quantity: 1,
            purchaseOrderItemId: null,
        ));

        self::assertCount(2, $ids);
        self::assertCount(2, $saved);
        self::assertSame('SN-001', (string) $saved[0]->serialNumber());
        self::assertSame('SN-002', (string) $saved[1]->serialNumber());
    }

    public function testAddsPurchaseOrderItemSuccessfully(): void
    {
        $entry   = $this->makeEntry(EntrySourceType::PURCHASE_ORDER, self::PO_ID);
        $product = $this->makeProduct(ProductTrackingType::NON_SERIALIZED);
        $poItem  = $this->makePurchaseOrderItem(10);

        $entryItemRepo = $this->createMock(EntryItemRepositoryInterface::class);
        $entryItemRepo->method('findByEntry')->willReturn([]);
        $entryItemRepo->expects($this->once())->method('save');

        $poItemRepo = $this->createMock(PurchaseOrderItemRepositoryInterface::class);
        $poItemRepo->method('findById')->willReturn($poItem);

        $poRepo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $poRepo->method('findById')->willReturn($this->makePurchaseOrder());

        $handler = $this->makeHandler(
            entry: $entry,
            product: $product,
            entryItemRepo: $entryItemRepo,
            purchaseOrderItemRepo: $poItemRepo,
            purchaseOrderRepo: $poRepo,
            idGenerator: $this->idGenerator(self::ITEM_ID),
        );

        $ids = ($handler)($this->command(quantity: 2, poItemId: self::PO_ITEM_ID));

        self::assertCount(1, $ids);
    }

    public function testThrowsWhenEntryNotFound(): void
    {
        $handler = new AddEntryItemHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $this->createMock(EntryItemRepositoryInterface::class),
            $this->createMock(ProductRepositoryInterface::class),
            $this->createMock(LocationRepositoryInterface::class),
            $this->createMock(PurchaseOrderItemRepositoryInterface::class),
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(EntryNotFoundException::class);

        ($handler)($this->command(quantity: 1));
    }

    public function testThrowsWhenProductNotFound(): void
    {
        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: null,
        );

        $this->expectException(ProductNotFoundException::class);

        ($handler)($this->command(quantity: 1));
    }

    public function testThrowsWhenLocationNotFound(): void
    {
        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: $this->makeProduct(ProductTrackingType::NON_SERIALIZED),
            locationExists: false,
        );

        $this->expectException(LocationNotFoundException::class);

        ($handler)($this->command(quantity: 1));
    }

    public function testThrowsWhenSerializedProductHasNoSerialNumbers(): void
    {
        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: $this->makeProduct(ProductTrackingType::SERIALIZED),
        );

        $this->expectException(InvalidEntrySerialException::class);

        ($handler)($this->command(quantity: 1));
    }

    public function testThrowsWhenSerialNumbersAreRepeatedInRequest(): void
    {
        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: $this->makeProduct(ProductTrackingType::SERIALIZED),
        );

        $this->expectException(InvalidEntrySerialException::class);

        ($handler)(new AddEntryItemCommand(
            entryId: self::ENTRY_ID,
            productId: self::PRODUCT_ID,
            locationId: self::LOCATION_ID,
            serialNumber: null,
            serialNumbers: ['SN-001', 'SN-001'],
            quantity: 1,
            purchaseOrderItemId: null,
        ));
    }

    public function testThrowsWhenSerialAlreadyExistsInStock(): void
    {
        $existingStock = SerializedStock::register(
            id: new SerializedStockIdValueObject('01HZ0000000000000000000090'),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serialNumber: new StockSerialNumberValueObject('SN-001'),
            locationId: new LocationIdValueObject(self::LOCATION_ID),
        );

        $serializedRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $serializedRepo->method('findBySerialNumber')->willReturn($existingStock);

        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: $this->makeProduct(ProductTrackingType::SERIALIZED),
            serializedRepo: $serializedRepo,
        );

        $this->expectException(SerializedStockAlreadyExistsException::class);

        ($handler)(new AddEntryItemCommand(
            entryId: self::ENTRY_ID,
            productId: self::PRODUCT_ID,
            locationId: self::LOCATION_ID,
            serialNumber: null,
            serialNumbers: ['SN-001'],
            quantity: 1,
            purchaseOrderItemId: null,
        ));
    }

    public function testThrowsWhenSerialAlreadyExistsInDraft(): void
    {
        $existingItem = EntryItem::createSerialized(
            id: new EntryItemIdValueObject('01HZ0000000000000000000091'),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            locationId: new LocationIdValueObject(self::LOCATION_ID),
            serialNumber: new StockSerialNumberValueObject('SN-001'),
        );

        $entryItemRepo = $this->createMock(EntryItemRepositoryInterface::class);

        $handler = $this->makeHandler(
            entry: $this->makeEntry(),
            product: $this->makeProduct(ProductTrackingType::SERIALIZED),
            entryItemRepo: $entryItemRepo,
            existingItems: [$existingItem],
        );

        $this->expectException(DuplicateEntrySerialException::class);

        ($handler)(new AddEntryItemCommand(
            entryId: self::ENTRY_ID,
            productId: self::PRODUCT_ID,
            locationId: self::LOCATION_ID,
            serialNumber: null,
            serialNumbers: ['SN-001'],
            quantity: 1,
            purchaseOrderItemId: null,
        ));
    }

    public function testThrowsWhenPurchaseOrderEntryHasNoPurchaseOrderItem(): void
    {
        $handler = $this->makeHandler(
            entry: $this->makeEntry(EntrySourceType::PURCHASE_ORDER, self::PO_ID),
            product: $this->makeProduct(ProductTrackingType::NON_SERIALIZED),
        );

        $this->expectException(InvalidEntrySourceException::class);

        ($handler)($this->command(quantity: 1));
    }

    public function testThrowsWhenPurchaseOrderItemProductDoesNotMatch(): void
    {
        $poItem = PurchaseOrderItem::create(
            id: new PurchaseOrderItemIdValueObject(self::PO_ITEM_ID),
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            productId: new ProductIdValueObject('01HZ0000000000000000000099'),
            quantityOrdered: 10,
        );

        $poItemRepo = $this->createMock(PurchaseOrderItemRepositoryInterface::class);
        $poItemRepo->method('findById')->willReturn($poItem);

        $handler = $this->makeHandler(
            entry: $this->makeEntry(EntrySourceType::PURCHASE_ORDER, self::PO_ID),
            product: $this->makeProduct(ProductTrackingType::NON_SERIALIZED),
            purchaseOrderItemRepo: $poItemRepo,
        );

        $this->expectException(InvalidEntrySourceException::class);

        ($handler)($this->command(quantity: 1, poItemId: self::PO_ITEM_ID));
    }

    public function testThrowsWhenQuantityExceedsPendingPurchaseOrderQuantity(): void
    {
        $poItem = $this->makePurchaseOrderItem(3);

        $poItemRepo = $this->createMock(PurchaseOrderItemRepositoryInterface::class);
        $poItemRepo->method('findById')->willReturn($poItem);

        $handler = $this->makeHandler(
            entry: $this->makeEntry(EntrySourceType::PURCHASE_ORDER, self::PO_ID),
            product: $this->makeProduct(ProductTrackingType::NON_SERIALIZED),
            purchaseOrderItemRepo: $poItemRepo,
            purchaseOrderRepo: $this->poRepository(),
        );

        $this->expectException(\App\Inventory\Domain\Exceptions\InsufficientStockException::class);

        ($handler)($this->command(quantity: 5, poItemId: self::PO_ITEM_ID));
    }

    public function testPersistsConditionAndNotes(): void
    {
        $entry   = $this->makeEntry();
        $product = $this->makeProduct(ProductTrackingType::NON_SERIALIZED);

        $saved = null;
        $entryItemRepo = $this->createMock(EntryItemRepositoryInterface::class);
        $entryItemRepo->method('findByEntry')->willReturn([]);
        $entryItemRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (EntryItem $item) use (&$saved): void {
                $saved = $item;
            });

        $handler = $this->makeHandler(
            entry: $entry,
            product: $product,
            entryItemRepo: $entryItemRepo,
            idGenerator: $this->idGenerator(self::ITEM_ID),
        );

        ($handler)($this->command(
            quantity: 2,
            condition: EntryItemCondition::DAMAGED,
            notes: 'Empaque roto',
        ));

        self::assertInstanceOf(EntryItem::class, $saved);
        self::assertSame(EntryItemCondition::DAMAGED, $saved->condition());
        self::assertSame('Empaque roto', $saved->notes());
    }
    private function command(
        int $quantity,
        ?string $poItemId = null,
        EntryItemCondition $condition = EntryItemCondition::GOOD,
        ?string $notes = null,
    ): AddEntryItemCommand {
        return new AddEntryItemCommand(
            entryId: self::ENTRY_ID,
            productId: self::PRODUCT_ID,
            locationId: self::LOCATION_ID,
            serialNumber: null,
            serialNumbers: null,
            quantity: $quantity,
            purchaseOrderItemId: $poItemId,
            condition: $condition,
            notes: $notes,
        );
    }

    private function makeHandler(
        Entry $entry,
        ?Product $product,
        ?Location $location = null,
        bool $locationExists = true,
        ?EntryItemRepositoryInterface $entryItemRepo = null,
        ?PurchaseOrderItemRepositoryInterface $purchaseOrderItemRepo = null,
        ?PurchaseOrderRepositoryInterface $purchaseOrderRepo = null,
        ?SerializedStockRepositoryInterface $serializedRepo = null,
        ?IdGeneratorInterface $idGenerator = null,
        array $existingItems = [],
    ): AddEntryItemHandler {
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $productRepo = $this->createMock(ProductRepositoryInterface::class);
        $productRepo->method('findById')->willReturn($product);

        $locationRepo = $this->createMock(LocationRepositoryInterface::class);
        $locationRepo->method('findById')->willReturn($locationExists ? ($location ?? $this->makeLocation()) : null);

        $entryItemRepo ??= $this->createMock(EntryItemRepositoryInterface::class);
        $entryItemRepo->method('findByEntry')->willReturn($existingItems);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->method('begin');
        $transactionManager->method('commit');

        return new AddEntryItemHandler(
            entryRepository: $entryRepo,
            entryItemRepository: $entryItemRepo,
            productRepository: $productRepo,
            locationRepository: $locationRepo,
            purchaseOrderItemRepository: $purchaseOrderItemRepo ?? $this->createMock(PurchaseOrderItemRepositoryInterface::class),
            purchaseOrderRepository: $purchaseOrderRepo ?? $this->createMock(PurchaseOrderRepositoryInterface::class),
            serializedStockRepository: $serializedRepo ?? $this->createMock(SerializedStockRepositoryInterface::class),
            transactionManager: $transactionManager,
            idGenerator: $idGenerator ?? $this->createMock(IdGeneratorInterface::class),
        );
    }

    private function makeEntry(
        EntrySourceType $sourceType = EntrySourceType::FOUND,
        ?string $purchaseOrderId = null,
    ): Entry {
        return Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENTRY-001',
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
            sourceType: $sourceType,
            purchaseOrderId: $purchaseOrderId !== null ? new PurchaseOrderIdValueObject($purchaseOrderId) : null,
            originReference: $sourceType === EntrySourceType::PURCHASE_ORDER ? null : 'Prueba',
        );
    }

    private function makeProduct(ProductTrackingType $trackingType): Product
    {
        return Product::add(
            id: new ProductIdValueObject(self::PRODUCT_ID),
            productCode: new ProductCodeAssignedBySupplierValueObject('PROD-001'),
            name: new ProductNameValueObject('Producto de prueba'),
            description: '',
            trackingType: $trackingType,
            isTransformable: false,
        );
    }

    private function makeLocation(): Location
    {
        return Location::create(
            id: new LocationIdValueObject(self::LOCATION_ID),
            name: new LocationNameValueObject('Bodega'),
            city: 'Quito',
            address: '',
            type: LocationType::WAREHOUSE,
        );
    }

    private function makePurchaseOrderItem(int $quantityOrdered): PurchaseOrderItem
    {
        return PurchaseOrderItem::create(
            id: new PurchaseOrderItemIdValueObject(self::PO_ITEM_ID),
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            quantityOrdered: $quantityOrdered,
        );
    }

    private function makePurchaseOrder(): PurchaseOrder
    {
        return PurchaseOrder::create(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            reference: 'PO-2024-001',
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
        );
    }

    private function poRepository(): PurchaseOrderRepositoryInterface
    {
        $repo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $repo->method('findById')->willReturn($this->makePurchaseOrder());

        return $repo;
    }

    private function idGenerator(string ...$ids): IdGeneratorInterface
    {
        $generator = $this->createMock(IdGeneratorInterface::class);
        $generator->method('generate')->willReturn(...$ids);

        return $generator;
    }
}
