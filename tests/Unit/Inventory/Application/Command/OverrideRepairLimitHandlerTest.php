<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\OverrideRepairLimit\OverrideRepairLimitCommand;
use App\Inventory\Application\Command\OverrideRepairLimit\OverrideRepairLimitHandler;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class OverrideRepairLimitHandlerTest extends TestCase
{
    private const PART_ID     = '01HZ0000000000000000000500';
    private const PRODUCT_ID  = '01HZ0000000000000000000501';
    private const REVISION_ID = '01HZ0000000000000000000502';
    private const ACTOR_ID    = '01HZ0000000000000000000503';
    private const EVENT_ID    = '01HZ0000000000000000000504';

    public function testAuthorizesOverrideAndRecordsEvent(): void
    {
        $part = PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SER-005',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            PartCondition::REPAIRED,
            CommercialCondition::USED,
        );

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);
        $partRepository->expects(self::once())->method('save')->with($part);

        $eventRepository = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepository->expects(self::once())->method('save');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::EVENT_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');
        $transactionManager->expects(self::never())->method('rollback');

        $handler = new OverrideRepairLimitHandler(
            $partRepository,
            $eventRepository,
            $idGenerator,
            $transactionManager,
        );

        $handler(new OverrideRepairLimitCommand(
            partInstanceId: self::PART_ID,
            reason: 'Autorizado por gerencia',
            actorId: self::ACTOR_ID,
        ));

        self::assertSame(self::ACTOR_ID, (string) $part->overrideGrantedBy());
        self::assertNotNull($part->overrideGrantedAt());
    }
}
