<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\Enums\CostAllocationMethod;
use App\Inventory\Domain\Enums\LandedCostStatus;
use App\Inventory\Domain\Enums\LandedCostType;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class LandedCostTest extends TestCase
{
    private const ID = '01HZ0000000000000000000300';
    private const ENTRY_ID = '01HZ0000000000000000000301';

    private function makeLandedCost(): LandedCost
    {
        return LandedCost::create(
            id: new LandedCostIdValueObject(self::ID),
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            type: LandedCostType::FREIGHT,
            amount: '100.00',
            currency: 'EUR',
            exchangeRate: '1.100000',
            allocationMethod: CostAllocationMethod::BY_VALUE,
            documentReference: 'DUA-001',
            notes: 'Flete',
        );
    }

    public function testCreatesDraftWithBaseAmount(): void
    {
        $landedCost = $this->makeLandedCost();

        self::assertSame('100.00', $landedCost->amount());
        self::assertSame('110.00', $landedCost->baseAmount());
        self::assertSame(LandedCostStatus::DRAFT, $landedCost->status());
        self::assertSame('EUR', $landedCost->currency());
        self::assertSame('1.100000', $landedCost->exchangeRate());
        self::assertNull($landedCost->allocatedAt());
    }

    public function testMarksAllocated(): void
    {
        $landedCost = $this->makeLandedCost();
        $allocatedAt = new DateTimeImmutable('2026-11-25');

        $landedCost->markAllocated($allocatedAt);

        self::assertSame(LandedCostStatus::ALLOCATED, $landedCost->status());
        self::assertSame($allocatedAt, $landedCost->allocatedAt());
    }

    public function testCancelsDraft(): void
    {
        $landedCost = $this->makeLandedCost();

        $landedCost->cancel();

        self::assertSame(LandedCostStatus::CANCELLED, $landedCost->status());
    }
}
