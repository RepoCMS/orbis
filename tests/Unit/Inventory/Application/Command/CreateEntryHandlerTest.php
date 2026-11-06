<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\CreateEntry\CreateEntryCommand;
use App\Inventory\Application\Command\CreateEntry\CreateEntryHandler;
use App\Inventory\Application\Exception\EntryReferenceAlreadyExistsException;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\EntryStatus;
use App\Inventory\Domain\Exceptions\InvalidEntryReferenceException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class CreateEntryHandlerTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000100';
    private const REFERENCE = 'ENT-2024-001';
    private const NOTES = 'Entrada de prueba';
    private const CREATED_BY = '01HZ0000000000000000000020';
    private const PO_ID = '01HZ0000000000000000000030';

    public function testCreatesNonPurchaseOrderEntrySuccessfully(): void
    {
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::ENTRY_ID);

        $savedEntries = [];
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findByReference')->willReturn(null);
        $entryRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Entry $e) use (&$savedEntries): void {
                $savedEntries[] = $e;
            });

        $poRepo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $poRepo->expects($this->never())->method('findById');

        $handler = new CreateEntryHandler($entryRepo, $poRepo, $idGenerator);

        $entryId = ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::FOUND->value,
            purchaseOrderId: null,
            originReference: 'Acta de hallazgo',
            notes: self::NOTES,
            totalCost: '150.50',
            createdBy: self::CREATED_BY,
        ));

        self::assertSame(self::ENTRY_ID, (string) $entryId);
        self::assertCount(1, $savedEntries);

        $entry = $savedEntries[0];
        self::assertSame(self::ENTRY_ID, (string) $entry->id());
        self::assertSame(self::REFERENCE, $entry->reference());
        self::assertSame(self::NOTES, $entry->notes());
        self::assertSame(EntryStatus::DRAFT, $entry->status());
        self::assertSame(EntrySourceType::FOUND, $entry->sourceType());
        self::assertSame('Acta de hallazgo', $entry->originReference());
        self::assertSame('150.50', $entry->totalCost());
        self::assertSame(self::CREATED_BY, (string) $entry->createdBy());
        self::assertNull($entry->confirmedAt());
    }

    public function testCreatesPurchaseOrderEntrySuccessfully(): void
    {
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::ENTRY_ID);

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findByReference')->willReturn(null);
        $entryRepo->expects($this->once())->method('save');

        $poRepo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $poRepo->method('findById')->willReturn($this->makePurchaseOrder());

        $handler = new CreateEntryHandler($entryRepo, $poRepo, $idGenerator);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::PURCHASE_ORDER->value,
            purchaseOrderId: self::PO_ID,
            originReference: null,
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenReferenceIsEmpty(): void
    {
        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(InvalidEntryReferenceException::class);

        ($handler)(new CreateEntryCommand(
            reference: '   ',
            sourceType: EntrySourceType::FOUND->value,
            purchaseOrderId: null,
            originReference: 'Origen',
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenSourceTypeIsMissing(): void
    {
        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(InvalidEntrySourceException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: '',
            purchaseOrderId: null,
            originReference: 'Origen',
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenSourceTypeIsInvalid(): void
    {
        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(InvalidEntrySourceException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: 'invented',
            purchaseOrderId: null,
            originReference: 'Origen',
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenPurchaseOrderIsNotFound(): void
    {
        $poRepo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $poRepo->method('findById')->willReturn(null);

        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $poRepo,
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(PurchaseOrderNotFoundException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::PURCHASE_ORDER->value,
            purchaseOrderId: self::PO_ID,
            originReference: null,
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenPurchaseOrderIsCancelled(): void
    {
        $purchaseOrder = $this->makePurchaseOrder();
        $purchaseOrder->cancel();

        $poRepo = $this->createMock(PurchaseOrderRepositoryInterface::class);
        $poRepo->method('findById')->willReturn($purchaseOrder);

        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $poRepo,
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(PurchaseOrderNotReceivableException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::PURCHASE_ORDER->value,
            purchaseOrderId: self::PO_ID,
            originReference: null,
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenPurchaseOrderIsProvidedForNonPurchaseOrderSource(): void
    {
        $handler = new CreateEntryHandler(
            $this->createMock(EntryRepositoryInterface::class),
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(InvalidEntrySourceException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::DONATION->value,
            purchaseOrderId: self::PO_ID,
            originReference: 'Donante',
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    public function testThrowsWhenReferenceAlreadyExists(): void
    {
        $existing = Entry::create(
            id: new EntryIdValueObject('01HZ0000000000000000000999'),
            reference: self::REFERENCE,
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
            sourceType: EntrySourceType::FOUND,
            originReference: 'Origen',
        );

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findByReference')->willReturn($existing);
        $entryRepo->expects($this->never())->method('save');

        $handler = new CreateEntryHandler(
            $entryRepo,
            $this->createMock(PurchaseOrderRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(EntryReferenceAlreadyExistsException::class);

        ($handler)(new CreateEntryCommand(
            reference: self::REFERENCE,
            sourceType: EntrySourceType::FOUND->value,
            purchaseOrderId: null,
            originReference: 'Origen',
            notes: null,
            totalCost: null,
            createdBy: self::CREATED_BY,
        ));
    }

    private function makePurchaseOrder(): PurchaseOrder
    {
        return PurchaseOrder::create(
            id: new PurchaseOrderIdValueObject(self::PO_ID),
            reference: 'PO-2024-001',
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
        );
    }
}
