<?php

declare(strict_types=1);

namespace App\Tests\Integration\Inventory;

use App\Inventory\Domain\Entities\Consumable;
use App\Inventory\Domain\Entities\PhysicalCount;
use App\Inventory\Domain\Entities\PhysicalCountItem;
use App\Inventory\Domain\Entities\RepairEvidence;
use App\Inventory\Domain\Entities\SubLocation;
use App\Inventory\Domain\Entities\TechnicianLoan;
use App\Inventory\Domain\Enums\EvidenceType;
use App\Inventory\Domain\Enums\PhysicalCountStatus;
use App\Inventory\Domain\Enums\SubLocationType;
use App\Inventory\Domain\Enums\TechnicianLoanStatus;
use App\Inventory\Domain\Repositories\ConsumableRepositoryInterface;
use App\Inventory\Domain\Repositories\PhysicalCountRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairEvidenceRepositoryInterface;
use App\Inventory\Domain\Repositories\SubLocationRepositoryInterface;
use App\Inventory\Domain\Repositories\TechnicianLoanRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ConsumableIdValueObject;
use App\Inventory\Domain\ValueObjects\PhysicalCountIdValueObject;
use App\Inventory\Domain\ValueObjects\PhysicalCountItemIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairEvidenceIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use App\Inventory\Domain\ValueObjects\SubLocationIdValueObject;
use App\Inventory\Domain\ValueObjects\TechnicianLoanIdValueObject;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('integration')]
final class InventoryPersistenceTest extends IntegrationTestCase
{
    private const REPAIR_ID              = '01J8XQ9W6K0000000000000101';
    private const CONSUMABLE_ID          = '01J8XQ9W6K0000000000000102';
    private const PHYSICAL_COUNT_ID      = '01J8XQ9W6K0000000000000103';
    private const PHYSICAL_COUNT_ITEM_1  = '01J8XQ9W6K0000000000000104';
    private const PHYSICAL_COUNT_ITEM_2  = '01J8XQ9W6K0000000000000105';
    private const LOCATION_ID            = '01J8XQ9W6K0000000000000106';
    private const USER_ID                = '01J8XQ9W6K0000000000000107';
    private const REPAIR_EVIDENCE_ID     = '01J8XQ9W6K0000000000000108';
    private const SUB_LOCATION_ROOT_ID   = '01J8XQ9W6K0000000000000109';
    private const SUB_LOCATION_SHELF_ID  = '01J8XQ9W6K0000000000000110';
    private const SUB_LOCATION_POS_ID    = '01J8XQ9W6K0000000000000111';
    private const TECHNICIAN_LOAN_ID     = '01J8XQ9W6K0000000000000112';
    private const PRODUCT_ID             = '01J8XQ9W6K0000000000000113';
    private const SERIALIZED_STOCK_ID    = '01J8XQ9W6K0000000000000114';
    private const FROM_TECHNICIAN_ID     = '01J8XQ9W6K0000000000000115';
    private const TO_TECHNICIAN_ID       = '01J8XQ9W6K0000000000000116';
    private const TICKET_ID              = '01J8XQ9W6K0000000000000117';

    public function testConsumablePersistsAndReloads(): void
    {
        $repository = self::getContainer()->get(ConsumableRepositoryInterface::class);
        self::assertInstanceOf(ConsumableRepositoryInterface::class, $repository);

        $consumable = Consumable::register(
            id:          new ConsumableIdValueObject(self::CONSUMABLE_ID),
            repairId:    new RepairIdValueObject(self::REPAIR_ID),
            productId:   self::PRODUCT_ID,
            productCode: 'P-001',
            productName: 'Pasta térmica',
            quantity:    2,
            unitCost:    3.75,
            notes:       'Uso en reparación',
        );

        $repository->save($consumable);
        $this->clearEntityManager();

        $reloaded = $repository->findById(new ConsumableIdValueObject(self::CONSUMABLE_ID));

        self::assertNotNull($reloaded);
        self::assertSame((string) $consumable->id(), (string) $reloaded->id());
        self::assertSame(self::REPAIR_ID, (string) $reloaded->repairId());
        self::assertSame(self::PRODUCT_ID, $reloaded->productId());
        self::assertSame('P-001', $reloaded->productCode());
        self::assertSame('Pasta térmica', $reloaded->productName());
        self::assertSame(2, $reloaded->quantity());
        self::assertSame(3.75, $reloaded->unitCost());
        self::assertSame('Uso en reparación', $reloaded->notes());

        self::assertCount(1, $repository->findByRepairId(new RepairIdValueObject(self::REPAIR_ID)));
    }

    public function testPhysicalCountPersistsWithItemsAndStatusTransitions(): void
    {
        $repository = self::getContainer()->get(PhysicalCountRepositoryInterface::class);
        self::assertInstanceOf(PhysicalCountRepositoryInterface::class, $repository);

        $count = PhysicalCount::start(
            id:         new PhysicalCountIdValueObject(self::PHYSICAL_COUNT_ID),
            locationId: self::LOCATION_ID,
            countedBy:  self::USER_ID,
            notes:      'Conteo mensual',
        );

        $count->addItem(PhysicalCountItem::record(
            id:            new PhysicalCountItemIdValueObject(self::PHYSICAL_COUNT_ITEM_1),
            physicalCount: $count,
            productCode:   'P-001',
            expectedQty:   10,
            countedQty:    8,
            notes:         'Faltante',
        ));

        $count->addItem(PhysicalCountItem::record(
            id:            new PhysicalCountItemIdValueObject(self::PHYSICAL_COUNT_ITEM_2),
            physicalCount: $count,
            productCode:   'P-002',
            expectedQty:   5,
            countedQty:    5,
        ));

        $repository->save($count);
        $this->clearEntityManager();

        $reloaded = $repository->findById(new PhysicalCountIdValueObject(self::PHYSICAL_COUNT_ID));

        self::assertNotNull($reloaded);
        self::assertSame(PhysicalCountStatus::DRAFT, $reloaded->status());
        self::assertSame(self::LOCATION_ID, $reloaded->locationId());
        self::assertSame(self::USER_ID, $reloaded->countedBy());
        self::assertSame('Conteo mensual', $reloaded->notes());
        self::assertCount(2, $reloaded->items());

        $itemsByCode = [];
        foreach ($reloaded->items() as $item) {
            $itemsByCode[$item->productCode()] = $item;
        }

        self::assertSame(-2, $itemsByCode['P-001']->difference());
        self::assertSame(0, $itemsByCode['P-002']->difference());
        self::assertCount(1, $repository->findByLocationId(self::LOCATION_ID));

        $reloaded->submit();
        $repository->save($reloaded);
        $this->clearEntityManager();

        $pending = $repository->findById(new PhysicalCountIdValueObject(self::PHYSICAL_COUNT_ID));
        self::assertNotNull($pending);
        self::assertSame(PhysicalCountStatus::PENDING_APPROVAL, $pending->status());

        $pending->approve(self::USER_ID);
        $repository->save($pending);
        $this->clearEntityManager();

        $approved = $repository->findById(new PhysicalCountIdValueObject(self::PHYSICAL_COUNT_ID));
        self::assertNotNull($approved);
        self::assertSame(PhysicalCountStatus::APPROVED, $approved->status());
        self::assertSame(self::USER_ID, $approved->approvedBy());
        self::assertNotNull($approved->approvedAt());
        self::assertCount(1, $approved->itemsNeedingAdjustment());
    }

    public function testRepairEvidencePersistsAndReloads(): void
    {
        $repository = self::getContainer()->get(RepairEvidenceRepositoryInterface::class);
        self::assertInstanceOf(RepairEvidenceRepositoryInterface::class, $repository);

        $evidence = RepairEvidence::upload(
            id:         new RepairEvidenceIdValueObject(self::REPAIR_EVIDENCE_ID),
            repairId:   new RepairIdValueObject(self::REPAIR_ID),
            filePath:   'var/evidences/repair-001.jpg',
            type:       EvidenceType::PHOTO,
            uploadedBy: self::USER_ID,
            notes:      'Antes de reparar',
        );

        $repository->save($evidence);
        $this->clearEntityManager();

        $reloaded = $repository->findById(new RepairEvidenceIdValueObject(self::REPAIR_EVIDENCE_ID));

        self::assertNotNull($reloaded);
        self::assertSame(self::REPAIR_ID, (string) $reloaded->repairId());
        self::assertSame('var/evidences/repair-001.jpg', $reloaded->filePath());
        self::assertSame(EvidenceType::PHOTO, $reloaded->type());
        self::assertSame(self::USER_ID, $reloaded->uploadedBy());
        self::assertSame('Antes de reparar', $reloaded->notes());

        self::assertCount(1, $repository->findByRepairId(new RepairIdValueObject(self::REPAIR_ID)));
    }

    public function testSubLocationHierarchyPersistsAndReloads(): void
    {
        $repository = self::getContainer()->get(SubLocationRepositoryInterface::class);
        self::assertInstanceOf(SubLocationRepositoryInterface::class, $repository);

        $root = SubLocation::create(
            id:         new SubLocationIdValueObject(self::SUB_LOCATION_ROOT_ID),
            locationId: self::LOCATION_ID,
            type:       SubLocationType::RACK,
            name:       'Rack A',
            code:       'R-01',
        );

        $shelf = SubLocation::create(
            id:         new SubLocationIdValueObject(self::SUB_LOCATION_SHELF_ID),
            locationId: self::LOCATION_ID,
            type:       SubLocationType::SHELF,
            name:       'Estante 1',
            code:       'S-01',
            parent:     $root,
        );

        $position = SubLocation::create(
            id:         new SubLocationIdValueObject(self::SUB_LOCATION_POS_ID),
            locationId: self::LOCATION_ID,
            type:       SubLocationType::POSITION,
            name:       'Posición 1',
            code:       'P-01',
            parent:     $shelf,
        );

        $repository->save($root);
        $repository->save($shelf);
        $repository->save($position);
        $this->clearEntityManager();

        $reloadedRoot = $repository->findById(new SubLocationIdValueObject(self::SUB_LOCATION_ROOT_ID));

        self::assertNotNull($reloadedRoot);
        self::assertSame(1, $reloadedRoot->depth());
        self::assertNull($reloadedRoot->parentId());
        self::assertCount(3, $repository->findByLocationId(self::LOCATION_ID));
        self::assertCount(1, $repository->findRootsByLocationId(self::LOCATION_ID));

        $children = $repository->findByParentId(self::SUB_LOCATION_ROOT_ID);
        self::assertCount(1, $children);
        self::assertSame(self::SUB_LOCATION_SHELF_ID, (string) $children[0]->id());
        self::assertSame(self::SUB_LOCATION_ROOT_ID, $children[0]->parentId());
        self::assertSame(2, $children[0]->depth());

        $grandChildren = $repository->findByParentId(self::SUB_LOCATION_SHELF_ID);
        self::assertCount(1, $grandChildren);
        self::assertSame(self::SUB_LOCATION_POS_ID, (string) $grandChildren[0]->id());
        self::assertSame(SubLocationType::POSITION, $grandChildren[0]->type());
        self::assertSame(3, $grandChildren[0]->depth());
    }

    public function testTechnicianLoanPersistsAndFiltersByStatus(): void
    {
        $repository = self::getContainer()->get(TechnicianLoanRepositoryInterface::class);
        self::assertInstanceOf(TechnicianLoanRepositoryInterface::class, $repository);

        $loan = TechnicianLoan::request(
            id:                new TechnicianLoanIdValueObject(self::TECHNICIAN_LOAN_ID),
            serializedStockId: self::SERIALIZED_STOCK_ID,
            fromTechnicianId:  self::FROM_TECHNICIAN_ID,
            toTechnicianId:    self::TO_TECHNICIAN_ID,
            ticketId:          self::TICKET_ID,
            notes:             'Préstamo temporal',
        );

        $repository->save($loan);
        $this->clearEntityManager();

        $reloaded = $repository->findById(new TechnicianLoanIdValueObject(self::TECHNICIAN_LOAN_ID));

        self::assertNotNull($reloaded);
        self::assertSame(TechnicianLoanStatus::PENDING_LOAN, $reloaded->status());
        self::assertSame(self::SERIALIZED_STOCK_ID, $reloaded->serializedStockId());
        self::assertSame(self::FROM_TECHNICIAN_ID, $reloaded->fromTechnicianId());
        self::assertSame(self::TO_TECHNICIAN_ID, $reloaded->toTechnicianId());
        self::assertSame(self::TICKET_ID, $reloaded->ticketId());
        self::assertCount(1, $repository->findAll('pending_loan'));
        self::assertCount(1, $repository->findByFromTechnician(self::FROM_TECHNICIAN_ID));
        self::assertCount(1, $repository->findByToTechnician(self::TO_TECHNICIAN_ID));

        $reloaded->approve(self::USER_ID);
        $repository->save($reloaded);
        $this->clearEntityManager();

        $approved = $repository->findById(new TechnicianLoanIdValueObject(self::TECHNICIAN_LOAN_ID));
        self::assertNotNull($approved);
        self::assertSame(TechnicianLoanStatus::APPROVED, $approved->status());
        self::assertSame(self::USER_ID, $approved->approvedBy());
        self::assertNotNull($approved->approvedAt());
        self::assertCount(1, $repository->findAll('approved'));
    }
}
