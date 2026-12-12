<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\UpdateSupplier\UpdateSupplierCommand;
use App\Inventory\Application\Command\UpdateSupplier\UpdateSupplierHandler;
use App\Inventory\Application\Exception\SupplierNotFoundException;
use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use PHPUnit\Framework\TestCase;

final class UpdateSupplierHandlerTest extends TestCase
{
    private const SUPPLIER_ID = '01HZ0000000000000000000001';

    public function testUpdatesSupplier(): void
    {
        $supplier = $this->supplier();

        $repository = $this->createMock(SupplierRepositoryInterface::class);
        $repository->method('findById')->willReturn($supplier);
        $repository->expects($this->once())->method('save')->with($supplier);

        $handler = new UpdateSupplierHandler($repository);

        $result = $handler(new UpdateSupplierCommand(
            supplierId: self::SUPPLIER_ID,
            name: 'ACME Parts',
            country: 'US',
            currency: 'eur',
            paymentTerms: 'NET 60',
            active: false,
        ));

        self::assertSame('ACME Parts', $result->name());
        self::assertSame('EUR', $result->currency());
        self::assertFalse($result->isActive());
    }

    public function testThrowsWhenSupplierDoesNotExist(): void
    {
        $repository = $this->createMock(SupplierRepositoryInterface::class);
        $repository->method('findById')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $handler = new UpdateSupplierHandler($repository);

        $this->expectException(SupplierNotFoundException::class);

        $handler(new UpdateSupplierCommand(
            supplierId: self::SUPPLIER_ID,
            name: 'ACME Parts',
            country: null,
            currency: 'USD',
            paymentTerms: null,
            active: null,
        ));
    }

    private function supplier(): Supplier
    {
        return Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: 'SUP-001',
            name: 'ACME Supplies',
            country: 'EC',
            currency: 'USD',
            paymentTerms: 'NET 30',
        );
    }
}
