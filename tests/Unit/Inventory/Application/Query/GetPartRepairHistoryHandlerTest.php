<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Query;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\GetPartRepairHistory\GetPartRepairHistoryHandler;
use App\Inventory\Application\Query\GetPartRepairHistory\GetPartRepairHistoryQuery;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\Repair;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\RepairPriority;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use PHPUnit\Framework\TestCase;

final class GetPartRepairHistoryHandlerTest extends TestCase
{
    private const PART_ID       = '01HZ0000000000000000000100';
    private const PRODUCT_ID    = '01HZ0000000000000000000101';
    private const REVISION_ID   = '01HZ0000000000000000000102';
    private const REPAIR_ID     = '01HZ0000000000000000000103';
    private const LABORATORY_ID = '01HZ0000000000000000000104';
    private const ASSIGNED_BY   = '01HZ0000000000000000000105';

    public function testReturnsRepairsForPart(): void
    {
        $part = PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SER-001',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            PartCondition::NEW,
            CommercialCondition::NEW,
        );

        $repair = Repair::openForPart(
            new RepairIdValueObject(self::REPAIR_ID),
            new PartInstanceIdValueObject(self::PART_ID),
            new LocationIdValueObject(self::LABORATORY_ID),
            new UserIdValueObject(self::ASSIGNED_BY),
            'Diagnóstico inicial',
            RepairPriority::HIGH,
        );
        $repair->start(new UserIdValueObject(self::ASSIGNED_BY));
        $repair->complete(diagnosis: 'Diagnóstico inicial');

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);

        $repairRepository = $this->createMock(RepairRepositoryInterface::class);
        $repairRepository->method('findByPartInstance')->willReturn([$repair]);

        $handler = new GetPartRepairHistoryHandler($partRepository, $repairRepository);
        $result = ($handler)(new GetPartRepairHistoryQuery(self::PART_ID));

        self::assertCount(1, $result);
        self::assertSame(self::REPAIR_ID, $result[0]->id);
        self::assertSame(self::PART_ID, $result[0]->partInstanceId);
        self::assertSame('completed', $result[0]->status);
        self::assertSame('repaired', $result[0]->result);
        self::assertSame('Diagnóstico inicial', $result[0]->diagnosis);
    }

    public function testThrowsWhenPartDoesNotExist(): void
    {
        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn(null);

        $repairRepository = $this->createMock(RepairRepositoryInterface::class);
        $repairRepository->expects(self::never())->method('findByPartInstance');

        $handler = new GetPartRepairHistoryHandler($partRepository, $repairRepository);

        $this->expectException(PartInstanceNotFoundException::class);

        ($handler)(new GetPartRepairHistoryQuery(self::PART_ID));
    }
}
