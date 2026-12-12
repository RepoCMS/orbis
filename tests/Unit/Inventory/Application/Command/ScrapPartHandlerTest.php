<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\ScrapPart\ScrapPartCommand;
use App\Inventory\Application\Command\ScrapPart\ScrapPartHandler;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Events\PartScrapped;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class ScrapPartHandlerTest extends TestCase
{
    private const PART_ID     = '01HZ0000000000000000000400';
    private const PRODUCT_ID  = '01HZ0000000000000000000401';
    private const REVISION_ID = '01HZ0000000000000000000402';
    private const ACTOR_ID    = '01HZ0000000000000000000403';
    private const EVENT_ID    = '01HZ0000000000000000000404';

    public function testScrapsPartAndPublishesEvent(): void
    {
        $part = PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SER-004',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            PartCondition::REPAIRED,
            CommercialCondition::USED,
        );

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);
        $partRepository->expects(self::once())->method('save')->with($part);

        $eventRepository = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepository->expects(self::once())->method('save');

        $stockRepository = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepository->expects(self::never())->method('findById');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::EVENT_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');
        $transactionManager->expects(self::never())->method('rollback');

        $eventPublisher = $this->createMock(DomainEventPublisherInterface::class);
        $eventPublisher->expects(self::once())
            ->method('publish')
            ->with(self::isInstanceOf(PartScrapped::class));

        $handler = new ScrapPartHandler(
            $partRepository,
            $eventRepository,
            $stockRepository,
            $idGenerator,
            $transactionManager,
            $eventPublisher,
        );

        $handler(new ScrapPartCommand(
            partInstanceId: self::PART_ID,
            disposition: 'scrapped',
            reason: 'Daño irreparable',
            actorId: self::ACTOR_ID,
            evidenceIds: [],
        ));

        self::assertSame(PartInstanceStatus::SCRAPPED, $part->status());
    }
}
