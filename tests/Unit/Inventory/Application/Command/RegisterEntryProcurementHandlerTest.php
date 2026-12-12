<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\RegisterEntryProcurement\RegisterEntryProcurementCommand;
use App\Inventory\Application\Command\RegisterEntryProcurement\RegisterEntryProcurementHandler;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryProcurement;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\EntryProcurementRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RegisterEntryProcurementHandlerTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000031';
    private const PO_ID    = '01HZ0000000000000000000032';
    private const USER_ID  = '01HZ0000000000000000000033';

    public function testCreatesProcurementForDraftPurchaseEntry(): void
    {
        $entry = $this->entry();
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $procurementRepo = $this->createMock(EntryProcurementRepositoryInterface::class);
        $procurementRepo->method('findByEntryId')->willReturn(null);
        $procurementRepo->expects(self::once())->method('save');

        $handler = new RegisterEntryProcurementHandler($entryRepo, $procurementRepo);
        $procurement = ($handler)($this->command());

        self::assertSame(self::ENTRY_ID, (string) $procurement->entryId());
        self::assertSame('INV-001', $procurement->supplierInvoice());
        self::assertSame('USD', $procurement->currency());
        self::assertSame((string) $entry->createdBy(), (string) $procurement->receivedBy());
    }

    public function testUpdatesExistingProcurement(): void
    {
        $entry = $this->entry();
        $existing = EntryProcurement::create(
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            supplierInvoice: 'OLD',
            packingList: null,
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('2026-11-20'),
            receivedBy: new UserIdValueObject(self::USER_ID),
        );

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $procurementRepo = $this->createMock(EntryProcurementRepositoryInterface::class);
        $procurementRepo->method('findByEntryId')->willReturn($existing);
        $procurementRepo->expects(self::once())->method('save')->with($existing);

        $handler = new RegisterEntryProcurementHandler($entryRepo, $procurementRepo);
        $procurement = ($handler)($this->command());

        self::assertSame($existing, $procurement);
        self::assertSame('INV-001', $existing->supplierInvoice());
    }

    public function testThrowsWhenEntryNotFound(): void
    {
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn(null);

        $handler = new RegisterEntryProcurementHandler(
            $entryRepo,
            $this->createMock(EntryProcurementRepositoryInterface::class),
        );

        $this->expectException(EntryNotFoundException::class);
        ($handler)($this->command());
    }

    public function testThrowsWhenEntryAlreadyConfirmed(): void
    {
        $entry = $this->entry();
        $entry->confirm(1);

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $handler = new RegisterEntryProcurementHandler(
            $entryRepo,
            $this->createMock(EntryProcurementRepositoryInterface::class),
        );

        $this->expectException(EntryAlreadyConfirmedException::class);
        ($handler)($this->command());
    }

    public function testThrowsWhenEntryIsNotPurchaseOrder(): void
    {
        $entry = Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENT-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
            sourceType: EntrySourceType::OPENING,
            originReference: 'Apertura',
        );

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $handler = new RegisterEntryProcurementHandler(
            $entryRepo,
            $this->createMock(EntryProcurementRepositoryInterface::class),
        );

        $this->expectException(InvalidEntrySourceException::class);
        ($handler)($this->command());
    }

    private function command(): RegisterEntryProcurementCommand
    {
        return new RegisterEntryProcurementCommand(
            entryId: self::ENTRY_ID,
            supplierInvoice: 'INV-001',
            packingList: 'PL-001',
            currency: 'usd',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('2026-11-20'),
            receivedBy: null,
            evidenceIds: ['ev-1'],
        );
    }

    private function entry(): Entry
    {
        return Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENT-001',
            notes: null,
            createdBy: new UserIdValueObject(self::USER_ID),
            sourceType: EntrySourceType::PURCHASE_ORDER,
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
        );
    }
}
