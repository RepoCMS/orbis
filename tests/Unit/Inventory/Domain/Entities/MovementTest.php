<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\Movement;
use App\Inventory\Domain\Enums\MovementType;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\MovementIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use PHPUnit\Framework\TestCase;

final class MovementTest extends TestCase
{
    private const MOVEMENT_ID = '01HZ0000000000000000000001';
    private const PRODUCT_ID = '01HZ0000000000000000000002';
    private const LOCATION_ID = '01HZ0000000000000000000003';
    private const ENTRY_ITEM_ID = '01HZ0000000000000000000004';
    private const USER_ID = '01HZ0000000000000000000005';

    public function testCreateStoresSourceEntryItemId(): void
    {
        $movement = $this->makeMovement(new EntryItemIdValueObject(self::ENTRY_ITEM_ID));

        self::assertSame(self::ENTRY_ITEM_ID, (string) $movement->sourceEntryItemId());
        self::assertSame(self::USER_ID, $movement->createdByUserId());
    }

    public function testCreateAllowsNullSourceEntryItemId(): void
    {
        $movement = $this->makeMovement(null);

        self::assertNull($movement->sourceEntryItemId());
    }

    private function makeMovement(?EntryItemIdValueObject $sourceEntryItemId): Movement
    {
        return Movement::create(
            id: new MovementIdValueObject(self::MOVEMENT_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            type: MovementType::ENTRY,
            sourceLocationId: null,
            destinationLocationId: new LocationIdValueObject(self::LOCATION_ID),
            serializedStockId: null,
            quantity: 1,
            createdByUserId: self::USER_ID,
            sourceEntryItemId: $sourceEntryItemId,
        );
    }
}
