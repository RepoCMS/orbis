<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\RegisterPartInstance\RegisterPartInstanceCommand;
use App\Inventory\Application\Command\RegisterPartInstance\RegisterPartInstanceHandler;
use App\Inventory\Application\Exception\DuplicatePartSerialException;
use App\Inventory\Application\Exception\DuplicateSourceStockException;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RegisterPartInstanceHandlerTest extends TestCase
{
    private const PRODUCT_ID  = '01HZ0000000000000000000001';
    private const REVISION_ID = '01HZ0000000000000000000002';
    private const STOCK_ID    = '01HZ0000000000000000000003';
    private const LOCATION_ID = '01HZ0000000000000000000004';
    private const ACTOR_ID    = '01HZ0000000000000000000005';

    public function testRejectsDuplicateSerial(): void
    {
        $existing = PartInstance::register(
            new PartInstanceIdValueObject('01HZ0000000000000000000099'),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SN-DUP',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
        );

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findBySerial')->willReturn($existing);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new RegisterPartInstanceHandler(
            $this->productRepo(),
            $this->revisionRepo(),
            $partRepo,
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
        );

        $this->expectException(DuplicatePartSerialException::class);

        ($handler)($this->command('SN-DUP', null));
    }

    public function testRejectsDuplicateSourceSerializedStock(): void
    {
        $existing = PartInstance::register(
            new PartInstanceIdValueObject('01HZ0000000000000000000099'),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SN-OTHER',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
        );

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findBySerial')->willReturn(null);
        $partRepo->method('findBySourceSerializedStock')->willReturn($existing);

        $stockRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepo->method('findById')->willReturn($this->makeStock());

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new RegisterPartInstanceHandler(
            $this->productRepo(),
            $this->revisionRepo(),
            $partRepo,
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $stockRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
        );

        $this->expectException(DuplicateSourceStockException::class);

        ($handler)($this->command('SN-NEW', self::STOCK_ID));
    }

    private function productRepo(): ProductRepositoryInterface
    {
        $repo = $this->createMock(ProductRepositoryInterface::class);
        $repo->method('findById')->willReturn(Product::add(
            new ProductIdValueObject(self::PRODUCT_ID),
            new ProductCodeAssignedBySupplierValueObject('PART-001'),
            new ProductNameValueObject('Parte de prueba'),
            'Producto de prueba',
            ProductTrackingType::SERIALIZED,
        ));

        return $repo;
    }

    private function revisionRepo(): PartNumberRevisionRepositoryInterface
    {
        $repo = $this->createMock(PartNumberRevisionRepositoryInterface::class);
        $repo->method('findById')->willReturn(PartNumberRevision::register(
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'PN-001',
            'A',
            PartNumberSource::LEGACY,
            null,
            new DateTimeImmutable(),
        ));

        return $repo;
    }

    private function makeStock(): SerializedStock
    {
        return SerializedStock::register(
            new SerializedStockIdValueObject(self::STOCK_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            new StockSerialNumberValueObject('SN-SOURCE'),
            new LocationIdValueObject(self::LOCATION_ID),
        );
    }

    private function command(string $serial, ?string $sourceStockId): RegisterPartInstanceCommand
    {
        return new RegisterPartInstanceCommand(
            productId: self::PRODUCT_ID,
            serial: $serial,
            revisionId: self::REVISION_ID,
            conditionInternal: 'new',
            conditionCommercial: 'new',
            sourceSerializedStockId: $sourceStockId,
            currentLocationId: self::LOCATION_ID,
            sourcePartInstanceId: null,
            actorId: self::ACTOR_ID,
        );
    }
}
