<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\TransformPart\TransformPartCommand;
use App\Inventory\Application\Command\TransformPart\TransformPartHandler;
use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Events\PartTransformed;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\MovementRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\TransformationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Inventory\Domain\ValueObjects\StockSerialNumberValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class TransformPartHandlerTest extends TestCase
{
    private const SOURCE_PART_ID = '01HZ0000000000000000000600';
    private const SOURCE_STOCK_ID = '01HZ0000000000000000000601';
    private const PRODUCT_ID = '01HZ0000000000000000000602';
    private const REVISION_ID = '01HZ0000000000000000000603';
    private const LAB_ID = '01HZ0000000000000000000604';
    private const ACTOR_ID = '01HZ0000000000000000000605';
    private const TRANSFORMATION_ID = '01HZ0000000000000000000606';
    private const TARGET_PART_ID = '01HZ0000000000000000000607';
    private const TARGET_STOCK_ID = '01HZ0000000000000000000608';
    private const EXIT_MOVEMENT_ID = '01HZ0000000000000000000609';
    private const ENTRY_MOVEMENT_ID = '01HZ0000000000000000000610';
    private const EVENT_ID = '01HZ0000000000000000000611';

    public function testTransformsPartAndCreatesTargetPart(): void
    {
        $laboratory = Location::create(
            id: new LocationIdValueObject(self::LAB_ID),
            name: new LocationNameValueObject('LAB'),
            city: 'Guayaquil',
            address: 'Main',
            type: LocationType::LABORATORY,
        );

        $sourceStock = SerializedStock::register(
            id: new SerializedStockIdValueObject(self::SOURCE_STOCK_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serialNumber: new StockSerialNumberValueObject('OLD-SER'),
            locationId: new LocationIdValueObject(self::LAB_ID),
        );

        $sourcePart = PartInstance::register(
            id: new PartInstanceIdValueObject(self::SOURCE_PART_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serial: 'OLD-SER',
            currentRevisionId: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            conditionInternal: PartCondition::REPAIRED,
            conditionCommercial: CommercialCondition::USED,
            sourceSerializedStockId: new SerializedStockIdValueObject(self::SOURCE_STOCK_ID),
            currentLocationId: new LocationIdValueObject(self::LAB_ID),
            reconditionCount: 1,
        );

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($sourcePart);
        $partRepository->expects(self::exactly(2))->method('save');

        $stockRepository = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepository->method('findById')->willReturn($sourceStock);
        $stockRepository->method('findBySerialNumber')->willReturn(null);
        $stockRepository->expects(self::exactly(2))->method('save');

        $revisionRepository = $this->createMock(PartNumberRevisionRepositoryInterface::class);
        $transformationRepository = $this->createMock(TransformationRepositoryInterface::class);
        $transformationRepository->expects(self::once())->method('save');

        $movementRepository = $this->createMock(MovementRepositoryInterface::class);
        $movementRepository->expects(self::exactly(2))->method('save');

        $eventRepository = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepository->expects(self::once())->method('save');

        $locationRepository = $this->createMock(LocationRepositoryInterface::class);
        $locationRepository->method('findById')->willReturn($laboratory);

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(
            self::TRANSFORMATION_ID,
            self::TARGET_PART_ID,
            self::TARGET_STOCK_ID,
            self::EXIT_MOVEMENT_ID,
            self::ENTRY_MOVEMENT_ID,
            self::EVENT_ID,
        );

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');
        $transactionManager->expects(self::never())->method('rollback');

        $eventPublisher = $this->createMock(DomainEventPublisherInterface::class);
        $eventPublisher->expects(self::once())
            ->method('publish')
            ->with(self::isInstanceOf(PartTransformed::class));

        $handler = new TransformPartHandler(
            $partRepository,
            $revisionRepository,
            $stockRepository,
            $transformationRepository,
            $movementRepository,
            $eventRepository,
            $locationRepository,
            $idGenerator,
            $transactionManager,
            $eventPublisher,
        );

        $transformationId = $handler(new TransformPartCommand(
            sourcePartInstanceId: self::SOURCE_PART_ID,
            serializedStockId: null,
            laboratoryId: self::LAB_ID,
            newProductId: null,
            newSerialNumber: 'NEW-SER',
            reason: 'Upgrade',
            performedById: self::ACTOR_ID,
            evidenceIds: [],
            approvedBy: null,
        ));

        self::assertSame(self::TRANSFORMATION_ID, (string) $transformationId);
        self::assertSame(PartInstanceStatus::TRANSFORMED, $sourcePart->status());
    }
}
