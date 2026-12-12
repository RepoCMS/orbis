<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\SendPartToLab\SendPartToLabCommand;
use App\Inventory\Application\Command\SendPartToLab\SendPartToLabHandler;
use App\Inventory\Application\Service\PartInstanceProvisioner;
use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\Repair;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class SendPartToLabHandlerTest extends TestCase
{
    private const PART_ID = '01HZ0000000000000000000500';
    private const PRODUCT_ID = '01HZ0000000000000000000501';
    private const REVISION_ID = '01HZ0000000000000000000502';
    private const LAB_ID = '01HZ0000000000000000000503';
    private const ACTOR_ID = '01HZ0000000000000000000504';
    private const REPAIR_ID = '01HZ0000000000000000000505';

    public function testSendsPartToLabAndOpensRepair(): void
    {
        $part = PartInstance::register(
            id: new PartInstanceIdValueObject(self::PART_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serial: 'SER-500',
            currentRevisionId: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            conditionInternal: PartCondition::NEW,
            conditionCommercial: CommercialCondition::NEW,
        );

        $laboratory = Location::create(
            id: new LocationIdValueObject(self::LAB_ID),
            name: new LocationNameValueObject('LAB'),
            city: 'Guayaquil',
            address: 'Main',
            type: LocationType::LABORATORY,
        );

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);
        $partRepository->expects(self::once())->method('save')->with($part);

        $repairRepository = $this->createMock(RepairRepositoryInterface::class);
        $repairRepository->expects(self::once())
            ->method('save')
            ->with(self::isInstanceOf(Repair::class));

        $stockRepository = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepository->expects(self::never())->method('findById');

        $locationRepository = $this->createMock(LocationRepositoryInterface::class);
        $locationRepository->method('findById')->willReturn($laboratory);

        $provisioner = $this->provisioner();

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::REPAIR_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');
        $transactionManager->expects(self::never())->method('rollback');

        $handler = new SendPartToLabHandler(
            $partRepository,
            $repairRepository,
            $stockRepository,
            $locationRepository,
            $provisioner,
            $idGenerator,
            $transactionManager,
        );

        $repairId = $handler(new SendPartToLabCommand(
            partInstanceId: self::PART_ID,
            serializedStockId: null,
            laboratoryId: self::LAB_ID,
            assignedById: self::ACTOR_ID,
            priority: null,
            notes: 'Diagnostic',
        ));

        self::assertSame(self::REPAIR_ID, (string) $repairId);
        self::assertSame(PartInstanceStatus::IN_LAB, $part->status());
    }

    public function testRejectsNonLaboratoryLocation(): void
    {
        $part = PartInstance::register(
            id: new PartInstanceIdValueObject(self::PART_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            serial: 'SER-501',
            currentRevisionId: new PartNumberRevisionIdValueObject(self::REVISION_ID),
        );

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);
        $partRepository->expects(self::never())->method('save');

        $repairRepository = $this->createMock(RepairRepositoryInterface::class);
        $repairRepository->expects(self::never())->method('save');

        $stockRepository = $this->createMock(SerializedStockRepositoryInterface::class);
        $locationRepository = $this->createMock(LocationRepositoryInterface::class);
        $locationRepository->method('findById')->willReturn(null);

        $provisioner = $this->provisioner();
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::never())->method('begin');

        $handler = new SendPartToLabHandler(
            $partRepository,
            $repairRepository,
            $stockRepository,
            $locationRepository,
            $provisioner,
            $idGenerator,
            $transactionManager,
        );

        $this->expectException(\App\Inventory\Application\Exception\InvalidPartInputException::class);

        $handler(new SendPartToLabCommand(
            partInstanceId: self::PART_ID,
            serializedStockId: null,
            laboratoryId: self::LAB_ID,
            assignedById: self::ACTOR_ID,
            priority: null,
            notes: null,
        ));
    }

    private function provisioner(): PartInstanceProvisioner
    {
        return new PartInstanceProvisioner(
            $this->createMock(PartInstanceRepositoryInterface::class),
            $this->createMock(PartNumberRevisionRepositoryInterface::class),
            $this->createMock(ProductRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );
    }
}
