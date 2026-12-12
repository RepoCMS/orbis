<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Service;

use App\Inventory\Application\Exception\InsufficientCostLayerQuantityException;
use App\Inventory\Application\Service\CostLayerAllocationService;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CostLayerAllocationServiceTest extends TestCase
{
    private const PRODUCT_ID = '01HZ0000000000000000000400';

    private function makeLayer(string $id, int $quantity, string $receivedAt): CostLayer
    {
        return CostLayer::create(
            id: new CostLayerIdValueObject($id),
            entryId: new EntryIdValueObject('01HZ0000000000000000000410'),
            entryItemId: new EntryItemIdValueObject($id),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partInstanceId: null,
            receivedQuantity: $quantity,
            unitCost: '10.00',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable($receivedAt),
        );
    }

    public function testConsumesOldestLayersFirst(): void
    {
        $oldest = $this->makeLayer('01HZ0000000000000000000401', 2, '2026-01-01');
        $newest = $this->makeLayer('01HZ0000000000000000000402', 5, '2026-02-01');

        $repo = $this->createMock(CostLayerRepositoryInterface::class);
        $repo->method('findOpenByProductForFifo')->willReturn([$oldest, $newest]);
        $repo->expects($this->exactly(2))->method('save');

        $service = new CostLayerAllocationService($repo, $this->createMock(IdGeneratorInterface::class));
        $consumed = $service->consume(
            new ProductIdValueObject(self::PRODUCT_ID),
            4,
            'write-off',
            new DateTimeImmutable(),
        );

        self::assertSame(4, $consumed);
        self::assertSame(0, $oldest->remainingQuantity());
        self::assertSame(3, $newest->remainingQuantity());
    }

    public function testReturnsZeroWhenNoLayersExist(): void
    {
        $repo = $this->createMock(CostLayerRepositoryInterface::class);
        $repo->method('findOpenByProductForFifo')->willReturn([]);

        $service = new CostLayerAllocationService($repo, $this->createMock(IdGeneratorInterface::class));

        self::assertSame(0, $service->consume(
            new ProductIdValueObject(self::PRODUCT_ID),
            3,
            'legacy',
            new DateTimeImmutable(),
        ));
    }

    public function testThrowsWhenLayersAreInsufficient(): void
    {
        $layer = $this->makeLayer('01HZ0000000000000000000403', 1, '2026-01-01');

        $repo = $this->createMock(CostLayerRepositoryInterface::class);
        $repo->method('findOpenByProductForFifo')->willReturn([$layer]);

        $service = new CostLayerAllocationService($repo, $this->createMock(IdGeneratorInterface::class));

        $this->expectException(InsufficientCostLayerQuantityException::class);

        $service->consume(new ProductIdValueObject(self::PRODUCT_ID), 2, 'test', new DateTimeImmutable());
    }
}
