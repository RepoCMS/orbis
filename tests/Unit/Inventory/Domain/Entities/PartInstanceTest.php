<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\Exceptions\RepairLimitReachedException;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use PHPUnit\Framework\TestCase;

final class PartInstanceTest extends TestCase
{
    private const PART_ID       = '01HZ0000000000000000000001';
    private const PRODUCT_ID    = '01HZ0000000000000000000002';
    private const REVISION_ID   = '01HZ0000000000000000000003';
    private const LOCATION_ID   = '01HZ0000000000000000000004';
    private const TERMINAL_ID   = '01HZ0000000000000000000005';
    private const ACTOR_ID      = '01HZ0000000000000000000006';
    private const SOURCE_STOCK  = '01HZ0000000000000000000007';

    public function testRegistersInStockWhenLocationIsProvided(): void
    {
        $part = $this->part();

        self::assertSame(PartInstanceStatus::IN_STOCK, $part->status());
        self::assertSame(PartCondition::NEW, $part->conditionInternal());
        self::assertSame(CommercialCondition::NEW, $part->conditionCommercial());
        self::assertSame(0, $part->reconditionCount());
        self::assertSame(self::SOURCE_STOCK, (string) $part->sourceSerializedStockId());
    }

    public function testInstallRemoveAndReturnToStock(): void
    {
        $part = $this->part();
        $part->install(self::TERMINAL_ID);

        self::assertTrue($part->isInstalled());
        self::assertSame(self::TERMINAL_ID, $part->currentTerminalAssignmentId());
        self::assertNull($part->currentLocationId());

        $part->remove();
        self::assertSame(PartInstanceStatus::REMOVED, $part->status());
        self::assertNotNull($part->removedAt());

        $part->returnToStock(new LocationIdValueObject(self::LOCATION_ID));
        self::assertSame(PartInstanceStatus::IN_STOCK, $part->status());
        self::assertSame(self::LOCATION_ID, (string) $part->currentLocationId());
    }

    public function testCannotReturnInstalledPart(): void
    {
        $part = $this->part();
        $part->install(self::TERMINAL_ID);

        $this->expectException(InventoryDomainException::class);
        $part->returnToStock(new LocationIdValueObject(self::LOCATION_ID));
    }

    public function testCompleteRepairIncrementsCountAndKeepsSerial(): void
    {
        $part = $this->part();
        $part->sendToLab(new LocationIdValueObject(self::LOCATION_ID));
        $part->completeRepair();

        self::assertSame(PartInstanceStatus::REPAIRED, $part->status());
        self::assertSame(1, $part->reconditionCount());
        self::assertSame(PartCondition::REPAIRED, $part->conditionInternal());
        self::assertSame(CommercialCondition::REFURBISHED, $part->conditionCommercial());
        self::assertSame('SN-001', $part->serial());
    }

    public function testRepairLimitRequiresOverride(): void
    {
        $part = PartInstance::register(
            id: new PartInstanceIdValueObject(self::PART_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serial: 'SN-001',
            currentRevisionId: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            conditionInternal: PartCondition::REPAIRED,
            conditionCommercial: CommercialCondition::REFURBISHED,
            currentLocationId: new LocationIdValueObject(self::LOCATION_ID),
            reconditionCount: 5,
            maxReconditionSnapshot: 5,
        );

        try {
            $part->assertCanBeIntervened();
            self::fail('Expected repair limit exception.');
        } catch (RepairLimitReachedException) {
            self::assertNull($part->overrideGrantedBy());
        }

        $actor = new UserIdValueObject(self::ACTOR_ID);
        $part->authorizeOverride($actor);

        $part->assertCanBeIntervened();
        self::assertSame(self::ACTOR_ID, (string) $part->overrideGrantedBy());

        $part->consumeOverride();
        self::assertNull($part->overrideGrantedBy());
    }

    public function testScrapMarksTerminalStatus(): void
    {
        $part = $this->part();
        $part->scrap(PartInstanceStatus::LOST);

        self::assertSame(PartInstanceStatus::LOST, $part->status());
        self::assertSame(PartCondition::SCRAPPED, $part->conditionInternal());
        self::assertNull($part->currentLocationId());
    }

    public function testCannotAssignCommercialNewAfterRepair(): void
    {
        $part = $this->part();
        $part->sendToLab(new LocationIdValueObject(self::LOCATION_ID));
        $part->completeRepair();

        $this->expectException(InventoryDomainException::class);
        $part->assignCommercialCondition(CommercialCondition::NEW);
    }

    private function part(): PartInstance
    {
        return PartInstance::register(
            id: new PartInstanceIdValueObject(self::PART_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serial: 'SN-001',
            currentRevisionId: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            sourceSerializedStockId: new SerializedStockIdValueObject(self::SOURCE_STOCK),
            currentLocationId: new LocationIdValueObject(self::LOCATION_ID),
        );
    }
}
