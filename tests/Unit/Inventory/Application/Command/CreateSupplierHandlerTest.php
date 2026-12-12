<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\CreateSupplier\CreateSupplierCommand;
use App\Inventory\Application\Command\CreateSupplier\CreateSupplierHandler;
use App\Inventory\Application\Exception\SupplierCodeAlreadyExistsException;
use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class CreateSupplierHandlerTest extends TestCase
{
    private const SUPPLIER_ID = '01HZ0000000000000000000001';

    public function testCreatesSupplier(): void
    {
        $repository = $this->createMock(SupplierRepositoryInterface::class);
        $repository->method('findByCode')->with('SUP-001')->willReturn(null);
        $repository->expects($this->once())
            ->method('save')
            ->with($this->callback(
                static fn (Supplier $supplier): bool => $supplier->code() === 'SUP-001'
                    && $supplier->name() === 'ACME Supplies'
                    && $supplier->currency() === 'USD',
            ));

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::SUPPLIER_ID);

        $handler = new CreateSupplierHandler($repository, $idGenerator);

        $supplier = $handler(new CreateSupplierCommand(
            code: ' sup-001 ',
            name: 'ACME Supplies',
            country: 'EC',
            currency: 'usd',
            paymentTerms: 'NET 30',
        ));

        self::assertSame(self::SUPPLIER_ID, (string) $supplier->id());
        self::assertSame('SUP-001', $supplier->code());
    }

    public function testRejectsDuplicateCode(): void
    {
        $existing = Supplier::create(
            id: new SupplierIdValueObject(self::SUPPLIER_ID),
            code: 'SUP-001',
            name: 'ACME Supplies',
        );

        $repository = $this->createMock(SupplierRepositoryInterface::class);
        $repository->method('findByCode')->willReturn($existing);
        $repository->expects($this->never())->method('save');

        $handler = new CreateSupplierHandler(
            $repository,
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(SupplierCodeAlreadyExistsException::class);

        $handler(new CreateSupplierCommand(
            code: 'sup-001',
            name: 'ACME Supplies',
            country: null,
            currency: 'USD',
            paymentTerms: null,
        ));
    }
}
