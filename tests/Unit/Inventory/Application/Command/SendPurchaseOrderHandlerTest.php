<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\SendPurchaseOrder\SendPurchaseOrderCommand;
use App\Inventory\Application\Command\SendPurchaseOrder\SendPurchaseOrderHandler;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Enums\PurchaseOrderStatus;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use PHPUnit\Framework\TestCase;

final class SendPurchaseOrderHandlerTest extends TestCase
{
    private const PO_ID       = '01HZ0000000000000000000001';
    private const SUPPLIER_ID = '01HZ0000000000000000000002';
    private const USER_ID     = '01HZ0000000000000000000003';

    public function testSendsDraftPurchaseOrder(): void
    {
        $po = PurchaseOrder::createDraft(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            supplierId: new SupplierIdValueObject(self::SUPPLIER_ID),
            reference: 'PO-2026-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
        );

        $repository = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $repository->method('findById')->willReturn($po);
        $repository->expects(self::once())->method('save')->with($po);

        $handler = new SendPurchaseOrderHandler($repository);
        ($handler)(new SendPurchaseOrderCommand(self::PO_ID));

        self::assertSame(PurchaseOrderStatus::OPEN, $po->status());
        self::assertNotNull($po->sentAt());
    }

    public function testThrowsWhenPurchaseOrderDoesNotExist(): void
    {
        $repository = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);

        $handler = new SendPurchaseOrderHandler($repository);

        $this->expectException(PurchaseOrderNotFoundException::class);

        ($handler)(new SendPurchaseOrderCommand(self::PO_ID));
    }
}
