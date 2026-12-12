<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Enums\PurchaseOrderStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PurchaseOrderTest extends TestCase
{
    private const PO_ID       = '01HZ0000000000000000000001';
    private const SUPPLIER_ID = '01HZ0000000000000000000002';
    private const USER_ID     = '01HZ0000000000000000000003';

    public function testCreateDraftHasDraftStatusAndProcurementMetadata(): void
    {
        $expectedAt = new DateTimeImmutable('2026-12-15 12:00:00');

        $po = PurchaseOrder::createDraft(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            supplierId: new SupplierIdValueObject(self::SUPPLIER_ID),
            reference: 'PO-2026-001',
            notes: 'Compra de prueba',
            createdBy: new UserIdValueObject(self::USER_ID),
            currency: 'usd',
            externalReference: 'EXT-001',
            incoterm: 'fob',
            expectedAt: $expectedAt,
        );

        self::assertSame(PurchaseOrderStatus::DRAFT, $po->status());
        self::assertSame('PO-2026-001', $po->reference());
        self::assertSame('USD', $po->currency());
        self::assertSame('EXT-001', $po->externalReference());
        self::assertSame('fob', $po->incoterm());
        self::assertSame($expectedAt, $po->expectedAt());
        self::assertNotNull($po->orderedAt());
        self::assertTrue($po->isDraft());
        self::assertFalse($po->canReceive());
    }

    public function testSendMovesDraftToOpen(): void
    {
        $po = $this->draft();
        $sentAt = new DateTimeImmutable('2026-11-30 09:00:00');

        $po->send($sentAt);

        self::assertSame(PurchaseOrderStatus::OPEN, $po->status());
        self::assertSame($sentAt, $po->sentAt());
        self::assertTrue($po->canReceive());
        self::assertFalse($po->isDraft());
    }

    public function testSendIsNoOpWhenAlreadyOpen(): void
    {
        $po = PurchaseOrder::create(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            reference: 'PO-2026-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
        );

        $po->send(new DateTimeImmutable('2026-11-30 09:00:00'));

        self::assertSame(PurchaseOrderStatus::OPEN, $po->status());
        self::assertNull($po->sentAt());
    }

    public function testSendRejectsCancelledPurchaseOrder(): void
    {
        $po = $this->draft();
        $po->cancel();

        $this->expectException(InventoryDomainException::class);

        $po->send();
    }

    public function testNonUsdPurchaseOrderRequiresExchangeRate(): void
    {
        $this->expectException(InventoryDomainException::class);

        PurchaseOrder::createDraft(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            supplierId: new SupplierIdValueObject(self::SUPPLIER_ID),
            reference: 'PO-2026-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
            currency: 'EUR',
        );
    }

    public function testExchangeRateMustHaveAtMostSixDecimals(): void
    {
        $this->expectException(InventoryDomainException::class);

        PurchaseOrder::createDraft(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            supplierId: new SupplierIdValueObject(self::SUPPLIER_ID),
            reference: 'PO-2026-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
            currency: 'EUR',
            exchangeRate: '1.1234567',
        );
    }

    private function draft(): PurchaseOrder
    {
        return PurchaseOrder::createDraft(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            supplierId: new SupplierIdValueObject(self::SUPPLIER_ID),
            reference: 'PO-2026-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
        );
    }
}
