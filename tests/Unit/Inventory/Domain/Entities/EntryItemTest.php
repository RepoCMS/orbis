<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Enums\EntryItemCondition;
use App\Inventory\Domain\Exceptions\InvalidEntryCostException;
use App\Inventory\Domain\Exceptions\InvalidEntryItemNotesException;
use App\Inventory\Domain\Exceptions\InvalidEntryItemQuantityException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use PHPUnit\Framework\TestCase;

final class EntryItemTest extends TestCase
{
    private const ITEM_ID = '01HZ0000000000000000000001';
    private const ENTRY_ID = '01HZ0000000000000000000002';
    private const PRODUCT_ID = '01HZ0000000000000000000003';
    private const LOCATION_ID = '01HZ0000000000000000000004';

    public function testCreateSerializedItemHasQuantityOne(): void
    {
        $item = $this->serializedItem();

        self::assertTrue($item->isSerialized());
        self::assertSame(1, $item->quantity());
        self::assertSame('SN-001', (string) $item->serialNumber());
    }

    public function testCreateNonserializedItemStoresQuantity(): void
    {
        $item = $this->nonserializedItem(8);

        self::assertFalse($item->isSerialized());
        self::assertSame(8, $item->quantity());
        self::assertNull($item->serialNumber());
    }

    public function testCreateNonserializedItemRejectsNonPositiveQuantity(): void
    {
        $this->expectException(InvalidEntryItemQuantityException::class);

        $this->nonserializedItem(0);
    }

    public function testUnitCostDefaultsToNull(): void
    {
        self::assertNull($this->serializedItem()->unitCost());
    }

    public function testUnitCostPreservesZero(): void
    {
        $item = $this->serializedItem(unitCost: '0');

        self::assertSame('0.00', $item->unitCost());
    }

    public function testUnitCostNormalizesTwoDecimals(): void
    {
        $item = $this->nonserializedItem(quantity: 3, unitCost: '12.5');

        self::assertSame('12.50', $item->unitCost());
    }

    public function testUnitCostRejectsInvalidFormat(): void
    {
        $this->expectException(InvalidEntryCostException::class);

        $this->serializedItem(unitCost: '12.345');
    }

    public function testConditionDefaultsToGoodAndNotesAreNormalized(): void
    {
        $item = $this->serializedItem();

        self::assertSame(EntryItemCondition::GOOD, $item->condition());
        self::assertNull($item->notes());
    }

    public function testStoresConditionAndNotes(): void
    {
        $item = $this->serializedItem(
            condition: EntryItemCondition::DAMAGED,
            notes: '  Caja golpeada  ',
        );

        self::assertSame(EntryItemCondition::DAMAGED, $item->condition());
        self::assertSame('Caja golpeada', $item->notes());
    }

    public function testRejectsNotesLongerThanLimit(): void
    {
        $this->expectException(InvalidEntryItemNotesException::class);

        $this->serializedItem(notes: str_repeat('a', 501));
    }

    private function serializedItem(
        ?string $unitCost = null,
        EntryItemCondition $condition = EntryItemCondition::GOOD,
        ?string $notes = null,
    ): EntryItem {
        return EntryItem::createSerialized(
            id: new EntryItemIdValueObject(self::ITEM_ID),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            locationId: new LocationIdValueObject(self::LOCATION_ID),
            serialNumber: new StockSerialNumberValueObject('SN-001'),
            unitCost: $unitCost,
            condition: $condition,
            notes: $notes,
        );
    }

    private function nonserializedItem(
        int $quantity,
        ?string $unitCost = null,
        EntryItemCondition $condition = EntryItemCondition::GOOD,
        ?string $notes = null,
    ): EntryItem {
        return EntryItem::createNonserialized(
            id: new EntryItemIdValueObject(self::ITEM_ID),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            locationId: new LocationIdValueObject(self::LOCATION_ID),
            quantity: $quantity,
            unitCost: $unitCost,
            condition: $condition,
            notes: $notes,
        );
    }
}
