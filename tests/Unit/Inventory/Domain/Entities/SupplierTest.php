<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use PHPUnit\Framework\TestCase;

final class SupplierTest extends TestCase
{
    private const SUPPLIER_ID = '01HZ0000000000000000000001';

    public function testCreatesActiveSupplierWithNormalizedValues(): void
    {
        $supplier = $this->supplier();

        self::assertSame('SUP-001', $supplier->code());
        self::assertSame('ACME Supplies', $supplier->name());
        self::assertSame('EC', $supplier->country());
        self::assertSame('USD', $supplier->currency());
        self::assertSame('NET 30', $supplier->paymentTerms());
        self::assertTrue($supplier->isActive());
    }

    public function testUpdatesFieldsAndKeepsCode(): void
    {
        $supplier = $this->supplier();

        $supplier->update(
            name: 'ACME Parts',
            country: 'US',
            currency: 'eur',
            paymentTerms: 'NET 60',
        );

        self::assertSame('SUP-001', $supplier->code());
        self::assertSame('ACME Parts', $supplier->name());
        self::assertSame('US', $supplier->country());
        self::assertSame('EUR', $supplier->currency());
        self::assertSame('NET 60', $supplier->paymentTerms());
    }

    public function testDeactivateAndActivate(): void
    {
        $supplier = $this->supplier();

        $supplier->deactivate();
        self::assertFalse($supplier->isActive());

        $supplier->activate();
        self::assertTrue($supplier->isActive());
    }

    public function testRejectsEmptyCode(): void
    {
        $this->expectException(InventoryDomainException::class);

        Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: ' ',
            name: 'ACME',
        );
    }

    public function testRejectsEmptyName(): void
    {
        $this->expectException(InventoryDomainException::class);

        Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: 'SUP-001',
            name: ' ',
        );
    }

    public function testRejectsInvalidCurrency(): void
    {
        $this->expectException(InventoryDomainException::class);

        Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: 'SUP-001',
            name: 'ACME',
            currency: 'US',
        );
    }

    private function supplier(): Supplier
    {
        return Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: ' sup-001 ',
            name: ' ACME Supplies ',
            country: ' EC ',
            currency: 'usd',
            paymentTerms: ' NET 30 ',
        );
    }
}
