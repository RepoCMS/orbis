<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Enums\PurchaseOrderItemStatus;
use App\Inventory\Domain\Exceptions\InsufficientStockException;
use App\Inventory\Domain\Exceptions\InvalidPurchaseOrderReceiptException;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use PHPUnit\Framework\TestCase;

final class PurchaseOrderItemTest extends TestCase
{
    private const ITEM_ID = '01HZ0000000000000000000011';
    private const PO_ID   = '01HZ0000000000000000000012';
    private const PRODUCT_ID = '01HZ0000000000000000000013';

    public function testCreateStartsPendingAndNormalizesPricing(): void
    {
        $item = PurchaseOrderItem::create(
            id: new PurchaseOrderItemIdValueObject(self::ITEM_ID),
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            quantityOrdered: 10,
            description: '  Repuesto de prueba  ',
            unitPrice: '12.5',
            discount: '1',
            taxRate: '19',
        );

        self::assertSame(PurchaseOrderItemStatus::PENDING, $item->status());
        self::assertSame('Repuesto de prueba', $item->description());
        self::assertSame('12.50', $item->unitPrice());
        self::assertSame('1.00', $item->discount());
        self::assertSame('19.00', $item->taxRate());
        self::assertSame(10, $item->quantityPending());
        self::assertFalse($item->isFullyReceived());
    }

    public function testReceiveUpdatesStatusFromPendingToPartialToReceived(): void
    {
        $item = $this->item(10);

        $item->receive(4);
        self::assertSame(PurchaseOrderItemStatus::PARTIAL, $item->status());
        self::assertSame(6, $item->quantityPending());

        $item->receive(6);
        self::assertSame(PurchaseOrderItemStatus::RECEIVED, $item->status());
        self::assertTrue($item->isFullyReceived());
    }

    public function testReceiveRejectsQuantityAbovePending(): void
    {
        $item = $this->item(5);

        $this->expectException(InsufficientStockException::class);

        $item->receive(6);
    }

    public function testCloseBackorderPreventsFurtherReceipts(): void
    {
        $item = $this->item(10);
        $item->receive(4);

        $item->closeBackorder('El proveedor descontinuó el producto.');

        self::assertSame(PurchaseOrderItemStatus::BACKORDER_CLOSED, $item->status());
        self::assertNotNull($item->backorderClosedAt());
        self::assertSame('El proveedor descontinuó el producto.', $item->backorderCloseReason());

        $this->expectException(InvalidPurchaseOrderReceiptException::class);

        $item->receive(1);
    }

    public function testFullyReceivedItemCannotBeClosedAsBackorder(): void
    {
        $item = $this->item(2);
        $item->receive(2);

        $this->expectException(InventoryDomainException::class);

        $item->closeBackorder('No aplica.');
    }

    public function testRejectsInvalidUnitPrice(): void
    {
        $this->expectException(InventoryDomainException::class);

        PurchaseOrderItem::create(
            id: new PurchaseOrderItemIdValueObject(self::ITEM_ID),
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            quantityOrdered: 1,
            unitPrice: '-5',
        );
    }

    private function item(int $quantityOrdered): PurchaseOrderItem
    {
        return PurchaseOrderItem::create(
            id: new PurchaseOrderItemIdValueObject(self::ITEM_ID),
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            quantityOrdered: $quantityOrdered,
        );
    }
}
