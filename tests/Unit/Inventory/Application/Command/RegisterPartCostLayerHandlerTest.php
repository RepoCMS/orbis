<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\RegisterPartCostLayer\RegisterPartCostLayerCommand;
use App\Inventory\Application\Command\RegisterPartCostLayer\RegisterPartCostLayerHandler;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RegisterPartCostLayerHandlerTest extends TestCase
{
    private const PRODUCT_ID = '01HZ0000000000000000000700';
    private const LAYER_ID = '01HZ0000000000000000000701';

    private function makeProduct(ProductTrackingType $trackingType = ProductTrackingType::NON_SERIALIZED): Product
    {
        return Product::add(
            new ProductIdValueObject(self::PRODUCT_ID),
            new ProductCodeAssignedBySupplierValueObject('P-001'),
            new ProductNameValueObject('Producto'),
            'Producto de prueba',
            $trackingType,
        );
    }

    public function testRegistersManualLayerWithEvidence(): void
    {
        $productRepo = $this->createMock(ProductRepositoryInterface::class);
        $productRepo->method('findById')->willReturn($this->makeProduct());

        $layerRepo = $this->createMock(CostLayerRepositoryInterface::class);
        $layerRepo->expects($this->once())->method('save');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::LAYER_ID);

        $handler = new RegisterPartCostLayerHandler($productRepo, $layerRepo, $idGenerator);

        $layer = ($handler)(new RegisterPartCostLayerCommand(
            productId: self::PRODUCT_ID,
            entryId: null,
            entryItemId: null,
            partInstanceId: null,
            quantity: 5,
            unitCost: '20.00',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('2026-11-20'),
            source: 'manual',
            evidenceIds: ['acta-001'],
        ));

        self::assertSame(self::LAYER_ID, (string) $layer->id());
        self::assertSame(5, $layer->receivedQuantity());
        self::assertSame('20.00', $layer->baseUnitCost());
    }

    public function testRequiresEvidence(): void
    {
        $productRepo = $this->createMock(ProductRepositoryInterface::class);
        $productRepo->method('findById')->willReturn($this->makeProduct());

        $handler = new RegisterPartCostLayerHandler(
            $productRepo,
            $this->createMock(CostLayerRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(\InvalidArgumentException::class);

        ($handler)(new RegisterPartCostLayerCommand(
            productId: self::PRODUCT_ID,
            entryId: null,
            entryItemId: null,
            partInstanceId: null,
            quantity: 5,
            unitCost: '20.00',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable(),
            source: 'manual',
            evidenceIds: [],
        ));
    }

    public function testSerializedProductRequiresPartInstance(): void
    {
        $productRepo = $this->createMock(ProductRepositoryInterface::class);
        $productRepo->method('findById')->willReturn($this->makeProduct(ProductTrackingType::SERIALIZED));

        $handler = new RegisterPartCostLayerHandler(
            $productRepo,
            $this->createMock(CostLayerRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(\InvalidArgumentException::class);

        ($handler)(new RegisterPartCostLayerCommand(
            productId: self::PRODUCT_ID,
            entryId: null,
            entryItemId: null,
            partInstanceId: null,
            quantity: 1,
            unitCost: '20.00',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable(),
            source: 'manual',
            evidenceIds: ['acta-001'],
        ));
    }
}
