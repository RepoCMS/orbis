<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\EntryStatus;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Exceptions\EntryWithoutItemsException;
use App\Inventory\Domain\Exceptions\InvalidEntryCostException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class EntryTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000001';
    private const PO_ID = '01HZ0000000000000000000003';
    private const USER_ID = '01HZ0000000000000000000002';

    private function makeEntry(
        string $reference = 'ENTRY-001',
        EntrySourceType $sourceType = EntrySourceType::FOUND,
        ?PurchaseOrderIdValueObject $purchaseOrderId = null,
        ?string $originReference = 'Prueba',
        ?string $totalCost = null,
    ): Entry {
        return Entry::create(
            new EntryIdValueObject(self::ENTRY_ID),
            $reference,
            'Notas de prueba',
            new UserIdValueObject(self::USER_ID),
            $sourceType,
            $purchaseOrderId,
            $originReference,
            $totalCost,
        );
    }

    public function testCreateReturnsDraftEntry(): void
    {
        $entry = $this->makeEntry();

        self::assertSame(EntryStatus::DRAFT, $entry->status());
        self::assertTrue($entry->isDraft());
        self::assertFalse($entry->isConfirmed());
        self::assertNull($entry->confirmedAt());
    }

    public function testCreateStoresReference(): void
    {
        $entry = $this->makeEntry('ENTRY-XYZ');
        self::assertSame('ENTRY-XYZ', $entry->reference());
    }

    public function testCreateStoresSourceTypeAndOriginReference(): void
    {
        $entry = $this->makeEntry(
            sourceType: EntrySourceType::DONATION,
            originReference: 'Donación fundación',
        );

        self::assertSame(EntrySourceType::DONATION, $entry->sourceType());
        self::assertSame('Donación fundación', $entry->originReference());
        self::assertNull($entry->purchaseOrderId());
    }

    public function testCreatePurchaseOrderEntryStoresPurchaseOrderId(): void
    {
        $entry = $this->makeEntry(
            sourceType: EntrySourceType::PURCHASE_ORDER,
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
            originReference: null,
        );

        self::assertSame(EntrySourceType::PURCHASE_ORDER, $entry->sourceType());
        self::assertSame(self::PO_ID, (string) $entry->purchaseOrderId());
        self::assertNull($entry->originReference());
    }

    public function testCreatePurchaseOrderWithoutPurchaseOrderThrowsException(): void
    {
        $this->expectException(InvalidEntrySourceException::class);

        $this->makeEntry(
            sourceType: EntrySourceType::PURCHASE_ORDER,
            originReference: null,
        );
    }

    public function testCreateNonPurchaseOrderWithPurchaseOrderThrowsException(): void
    {
        $this->expectException(InvalidEntrySourceException::class);

        $this->makeEntry(
            sourceType: EntrySourceType::FOUND,
            purchaseOrderId: new PurchaseOrderIdValueObject(self::PO_ID),
        );
    }

    public function testCreateNonPurchaseOrderWithoutOriginReferenceThrowsException(): void
    {
        $this->expectException(InvalidEntrySourceException::class);

        $this->makeEntry(originReference: null);
    }

    public function testCreateRejectsOriginReferenceLongerThan255Characters(): void
    {
        $this->expectException(InvalidEntrySourceException::class);

        $this->makeEntry(originReference: str_repeat('a', 256));
    }

    public function testCreateStoresNormalizedTotalCost(): void
    {
        $entry = $this->makeEntry(totalCost: '15.5');

        self::assertSame('15.50', $entry->totalCost());
    }

    public function testCreatePreservesZeroTotalCost(): void
    {
        $entry = $this->makeEntry(totalCost: '0');

        self::assertSame('0.00', $entry->totalCost());
    }

    public function testCreateRejectsInvalidTotalCost(): void
    {
        $this->expectException(InvalidEntryCostException::class);

        $this->makeEntry(totalCost: '10.999');
    }

    public function testLegacyMigrationDetection(): void
    {
        $entry = Entry::reconstitute(
            new EntryIdValueObject(self::ENTRY_ID),
            'ENTRY-LEGACY',
            EntryStatus::DRAFT,
            null,
            new UserIdValueObject(self::USER_ID),
            new DateTimeImmutable('2025-01-15 10:00:00'),
            null,
            EntrySourceType::UNKNOWN,
            null,
            'Migración legacy',
            null,
        );

        self::assertTrue($entry->isLegacyMigration());
    }

    public function testNewUnknownEntryIsNotLegacy(): void
    {
        self::assertFalse($this->makeEntry(sourceType: EntrySourceType::UNKNOWN, originReference: 'Hallazgo')->isLegacyMigration());
    }

    public function testConfirmSetsStatusAndTimestamp(): void
    {
        $entry = $this->makeEntry();
        $entry->confirm(1);

        self::assertSame(EntryStatus::CONFIRMED, $entry->status());
        self::assertTrue($entry->isConfirmed());
        self::assertNotNull($entry->confirmedAt());
    }

    public function testConfirmWithoutItemsThrowsException(): void
    {
        $entry = $this->makeEntry();

        $this->expectException(EntryWithoutItemsException::class);
        $entry->confirm(0);
    }

    public function testDoubleConfirmThrowsException(): void
    {
        $entry = $this->makeEntry();
        $entry->confirm(1);

        $this->expectException(EntryAlreadyConfirmedException::class);
        $entry->confirm(1);
    }

    public function testCancelFromDraftSetsStatusCancelled(): void
    {
        $entry = $this->makeEntry();
        $entry->cancel();

        self::assertSame(EntryStatus::CANCELLED, $entry->status());
    }

    public function testCancelAfterConfirmThrowsException(): void
    {
        $entry = $this->makeEntry();
        $entry->confirm(1);

        $this->expectException(EntryAlreadyConfirmedException::class);
        $entry->cancel();
    }

    public function testUpdateChangesOriginReferenceAndNormalizesTotalCost(): void
    {
        $entry = $this->makeEntry();

        $entry->update('ENTRY-UPDATED', 'Notas nuevas', '0', 'Hallazgo bodega');

        self::assertSame('ENTRY-UPDATED', $entry->reference());
        self::assertSame('Notas nuevas', $entry->notes());
        self::assertSame('Hallazgo bodega', $entry->originReference());
        self::assertSame('0.00', $entry->totalCost());
    }
}
