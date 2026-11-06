<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\ConfirmEntry\ConfirmEntryCommand;
use App\Inventory\Application\Command\ConfirmEntry\ConfirmEntryHandler;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\EntryStatus;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\EntryItemRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\NonserializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderItemRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Uid\Ulid;

#[Group('integration')]
#[Group('integration-inventory')]
final class LegacyEntryConfirmationTest extends IntegrationTestCase
{
    public function testLegacyDraftWithValidPurchaseOrderConfirmsAndUpdatesPurchaseOrder(): void
    {
        [$entry, $purchaseOrder, $purchaseOrderItem] = $this->createLegacyEntry(5, 2);

        $handler = static::getContainer()->get(ConfirmEntryHandler::class);
        $handler(new ConfirmEntryCommand((string) $entry->id()));

        $reloadedEntry = static::getContainer()->get(EntryRepositoryInterface::class)
            ->findById($entry->id());

        self::assertNotNull($reloadedEntry);
        self::assertTrue($reloadedEntry->status() === EntryStatus::CONFIRMED);

        $reloadedPurchaseOrder = static::getContainer()->get(PurchaseOrderRepositoryInterface::class)
            ->findById($purchaseOrder->id());
        self::assertNotNull($reloadedPurchaseOrder);
        self::assertSame('partial', $reloadedPurchaseOrder->status()->value);

        $stock = static::getContainer()->get(NonserializedStockRepositoryInterface::class)
            ->findByProductAndLocation(
                new ProductIdValueObject($this->productId),
                new LocationIdValueObject($this->locationId),
            );

        self::assertNotNull($stock);
        self::assertSame(2, $stock->quantity());
        self::assertSame(2, $purchaseOrderItem->quantityReceived());
    }

    public function testLegacyDraftWithCancelledPurchaseOrderIsRejected(): void
    {
        [$entry, $purchaseOrder] = $this->createLegacyEntry(5, 2, cancelPurchaseOrder: true);

        $handler = static::getContainer()->get(ConfirmEntryHandler::class);

        try {
            $handler(new ConfirmEntryCommand((string) $entry->id()));
            self::fail('Expected PurchaseOrderNotReceivableException.');
        } catch (PurchaseOrderNotReceivableException) {
        }

        $reloadedEntry = static::getContainer()->get(EntryRepositoryInterface::class)
            ->findById($entry->id());

        self::assertNotNull($reloadedEntry);
        self::assertTrue($reloadedEntry->status() === EntryStatus::DRAFT);

        $stock = static::getContainer()->get(NonserializedStockRepositoryInterface::class)
            ->findByProductAndLocation(
                new ProductIdValueObject($this->productId),
                new LocationIdValueObject($this->locationId),
            );

        self::assertNull($stock);
        self::assertSame('cancelled', $purchaseOrder->status()->value);
    }

    public function testLegacyDraftWithMissingPurchaseOrderIsRejected(): void
    {
        $entry = $this->createLegacyEntryWithoutPurchaseOrder();

        $handler = static::getContainer()->get(ConfirmEntryHandler::class);

        try {
            $handler(new ConfirmEntryCommand((string) $entry->id()));
            self::fail('Expected PurchaseOrderNotReceivableException.');
        } catch (PurchaseOrderNotReceivableException) {
        }

        $reloadedEntry = static::getContainer()->get(EntryRepositoryInterface::class)
            ->findById($entry->id());

        self::assertNotNull($reloadedEntry);
        self::assertTrue($reloadedEntry->status() === EntryStatus::DRAFT);

        $stock = static::getContainer()->get(NonserializedStockRepositoryInterface::class)
            ->findByProductAndLocation(
                new ProductIdValueObject($this->productId),
                new LocationIdValueObject($this->locationId),
            );

        self::assertNull($stock);
    }

    private string $productId;

    private string $locationId;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productId  = (string) new Ulid();
        $this->locationId = (string) new Ulid();
        $this->userId     = (string) new Ulid();

        $product = Product::add(
            new ProductIdValueObject($this->productId),
            new ProductCodeAssignedBySupplierValueObject('LEGACY-' . substr($this->productId, -8)),
            new ProductNameValueObject('Legacy product'),
            'Legacy confirmation test',
            ProductTrackingType::NON_SERIALIZED,
        );
        static::getContainer()->get(ProductRepositoryInterface::class)->save($product);

        $location = Location::create(
            new LocationIdValueObject($this->locationId),
            new LocationNameValueObject('Legacy location ' . substr($this->locationId, -6)),
            'Ciudad',
            'Dirección',
            LocationType::WAREHOUSE,
        );
        static::getContainer()->get(LocationRepositoryInterface::class)->save($location);
    }

    /**
     * @return array{0: Entry, 1: PurchaseOrder, 2: PurchaseOrderItem}
     */
    private function createLegacyEntry(int $ordered, int $received, bool $cancelPurchaseOrder = false): array
    {
        $purchaseOrder = PurchaseOrder::create(
            new PurchaseOrderIdValueObject((string) new Ulid()),
            'LEGACY-PO-' . substr((string) new Ulid(), -8),
            null,
            new UserIdValueObject($this->userId),
        );

        if ($cancelPurchaseOrder) {
            $purchaseOrder->cancel();
        }

        static::getContainer()->get(PurchaseOrderRepositoryInterface::class)->save($purchaseOrder);

        $purchaseOrderItem = PurchaseOrderItem::create(
            new PurchaseOrderItemIdValueObject((string) new Ulid()),
            $purchaseOrder->id(),
            new ProductIdValueObject($this->productId),
            $ordered,
        );
        static::getContainer()->get(PurchaseOrderItemRepositoryInterface::class)->save($purchaseOrderItem);

        $entry = Entry::reconstitute(
            new EntryIdValueObject((string) new Ulid()),
            'LEGACY-ENTRY-' . substr((string) new Ulid(), -8),
            EntryStatus::DRAFT,
            null,
            new UserIdValueObject($this->userId),
            new \DateTimeImmutable(),
            null,
            EntrySourceType::UNKNOWN,
            null,
            'Migración legacy',
            null,
        );
        static::getContainer()->get(EntryRepositoryInterface::class)->save($entry);

        $item = EntryItem::createNonserialized(
            new EntryItemIdValueObject((string) new Ulid()),
            $entry->id(),
            new ProductIdValueObject($this->productId),
            new LocationIdValueObject($this->locationId),
            $received,
            $purchaseOrderItem->id(),
        );
        static::getContainer()->get(EntryItemRepositoryInterface::class)->save($item);

        return [$entry, $purchaseOrder, $purchaseOrderItem];
    }

    private function createLegacyEntryWithoutPurchaseOrder(): Entry
    {
        $entry = Entry::reconstitute(
            new EntryIdValueObject((string) new Ulid()),
            'LEGACY-MISSING-' . substr((string) new Ulid(), -8),
            EntryStatus::DRAFT,
            null,
            new UserIdValueObject($this->userId),
            new \DateTimeImmutable(),
            null,
            EntrySourceType::UNKNOWN,
            null,
            'Migración legacy',
            null,
        );
        static::getContainer()->get(EntryRepositoryInterface::class)->save($entry);

        $item = EntryItem::createNonserialized(
            new EntryItemIdValueObject((string) new Ulid()),
            $entry->id(),
            new ProductIdValueObject($this->productId),
            new LocationIdValueObject($this->locationId),
            1,
            new PurchaseOrderItemIdValueObject((string) new Ulid()),
        );
        static::getContainer()->get(EntryItemRepositoryInterface::class)->save($item);

        return $entry;
    }
}
