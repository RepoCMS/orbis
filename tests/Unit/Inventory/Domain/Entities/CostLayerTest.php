<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Enums\CostLayerSource;
use App\Inventory\Domain\Enums\CostLayerStatus;
use App\Inventory\Domain\Exceptions\InvalidCostLayerException;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CostLayerTest extends TestCase
{
    private const LAYER_ID = '01HZ0000000000000000000200';
    private const ENTRY_ID = '01HZ0000000000000000000201';
    private const ENTRY_ITEM_ID = '01HZ0000000000000000000202';
    private const PRODUCT_ID = '01HZ0000000000000000000203';

    private function makeLayer(int $quantity = 10, string $unitCost = '100.00', string $rate = '1.100000'): CostLayer
    {
        return CostLayer::create(
            id: new CostLayerIdValueObject(self::LAYER_ID),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            entryItemId: new EntryItemIdValueObject(self::ENTRY_ITEM_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partInstanceId: null,
            receivedQuantity: $quantity,
            unitCost: $unitCost,
            currency: 'EUR',
            exchangeRate: $rate,
            receivedAt: new DateTimeImmutable('2026-11-20'),
        );
    }

    public function testCreatesReceiptLayerWithBaseCost(): void
    {
        $layer = $this->makeLayer();

        self::assertSame(10, $layer->receivedQuantity());
        self::assertSame(10, $layer->remainingQuantity());
        self::assertSame('110.00', $layer->baseUnitCost());
        self::assertSame('110.00', $layer->landedUnitCost());
        self::assertSame('0.00', $layer->allocatedLandedCost());
        self::assertSame(CostLayerStatus::OPEN, $layer->status());
        self::assertSame(CostLayerSource::RECEIPT, $layer->source());
    }

    public function testReceiptRequiresEntryAndEntryItem(): void
    {
        $this->expectException(InvalidCostLayerException::class);

        CostLayer::create(
            id: new CostLayerIdValueObject(self::LAYER_ID),
            entryId: null,
            entryItemId: null,
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partInstanceId: null,
            receivedQuantity: 1,
            unitCost: '10.00',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable(),
        );
    }

    public function testAllocatesLandedCostAndRecomputesUnitCost(): void
    {
        $layer = $this->makeLayer();

        $layer->allocateLandedCost('50.00');

        self::assertSame('50.00', $layer->allocatedLandedCost());
        self::assertSame('115.00', $layer->landedUnitCost());
    }

    public function testConsumesPartiallyAndFully(): void
    {
        $layer = $this->makeLayer();

        $layer->consume(4);
        self::assertSame(6, $layer->remainingQuantity());
        self::assertSame(CostLayerStatus::OPEN, $layer->status());

        $layer->consume(6);
        self::assertSame(0, $layer->remainingQuantity());
        self::assertSame(CostLayerStatus::CONSUMED, $layer->status());
    }

    public function testRejectsConsumingMoreThanRemaining(): void
    {
        $this->expectException(InvalidCostLayerException::class);

        $this->makeLayer()->consume(11);
    }
}
