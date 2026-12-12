<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\AllocateLandedCost\AllocateLandedCostCommand;
use App\Inventory\Application\Command\AllocateLandedCost\AllocateLandedCostHandler;
use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\LandedCostType;
use App\Inventory\Domain\Repositories\CostLayerAdjustmentRepositoryInterface;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AllocateLandedCostHandlerTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000500';
    private const LANDED_COST_ID = '01HZ0000000000000000000501';
    private const CREATED_BY = '01HZ0000000000000000000502';

    private function makeEntry(): Entry
    {
        return Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENTRY-001',
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
            sourceType: EntrySourceType::FOUND,
            originReference: 'Test',
        );
    }

    private function makeLandedCost(): LandedCost
    {
        return LandedCost::create(
            id: new LandedCostIdValueObject(self::LANDED_COST_ID),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            type: LandedCostType::FREIGHT,
            amount: '80.00',
            currency: 'USD',
            exchangeRate: '1',
            allocationMethod: CostAllocationMethod::BY_VALUE,
        );
    }

    private function makeLayer(string $id, string $unitCost, int $quantity): CostLayer
    {
        return CostLayer::create(
            id: new CostLayerIdValueObject($id),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            entryItemId: new EntryItemIdValueObject($id),
            productId: new ProductIdValueObject('01HZ0000000000000000000503'),
            partInstanceId: null,
            receivedQuantity: $quantity,
            unitCost: $unitCost,
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('2026-01-01'),
        );
    }

    public function testAllocatesByValueAndMarksAllocated(): void
    {
        $landedCost = $this->makeLandedCost();
        $first = $this->makeLayer('01HZ0000000000000000000504', '10.00', 2);
        $second = $this->makeLayer('01HZ0000000000000000000505', '30.00', 2);

        $landedCostRepo = $this->createMock(LandedCostRepositoryInterface::class);
        $landedCostRepo->method('findById')->willReturn($landedCost);
        $landedCostRepo->expects($this->once())->method('save')->with($landedCost);

        $layerRepo = $this->createMock(CostLayerRepositoryInterface::class);
        $layerRepo->method('findByEntry')->willReturn([$first, $second]);
        $layerRepo->expects($this->exactly(2))->method('save');

        $adjustmentRepo = $this->createMock(CostLayerAdjustmentRepositoryInterface::class);
        $adjustmentRepo->expects($this->never())->method('save');

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($this->makeEntry());

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn('01HZ0000000000000000000506');

        $handler = new AllocateLandedCostHandler(
            landedCostRepository: $landedCostRepo,
            costLayerRepository: $layerRepo,
            adjustmentRepository: $adjustmentRepo,
            entryRepository: $entryRepo,
            idGenerator: $idGenerator,
        );

        ($handler)(new AllocateLandedCostCommand(self::LANDED_COST_ID));

        self::assertSame('20.00', $first->allocatedLandedCost());
        self::assertSame('20.00', $first->landedUnitCost());
        self::assertSame('60.00', $second->allocatedLandedCost());
        self::assertSame('60.00', $second->landedUnitCost());
        self::assertTrue($landedCost->isAllocated());
    }

    public function testDoesNotAllocateTwice(): void
    {
        $landedCost = $this->makeLandedCost();
        $landedCost->markAllocated(new DateTimeImmutable());

        $landedCostRepo = $this->createMock(LandedCostRepositoryInterface::class);
        $landedCostRepo->method('findById')->willReturn($landedCost);
        $landedCostRepo->expects($this->never())->method('save');

        $handler = new AllocateLandedCostHandler(
            landedCostRepository: $landedCostRepo,
            costLayerRepository: $this->createMock(CostLayerRepositoryInterface::class),
            adjustmentRepository: $this->createMock(CostLayerAdjustmentRepositoryInterface::class),
            entryRepository: $this->createMock(EntryRepositoryInterface::class),
            idGenerator: $this->createMock(IdGeneratorInterface::class),
        );

        $result = ($handler)(new AllocateLandedCostCommand(self::LANDED_COST_ID));

        self::assertSame($landedCost, $result);
    }
}
