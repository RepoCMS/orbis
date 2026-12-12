<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Entities\EntryProcurement;
use App\Inventory\Domain\Exceptions\InvalidEntryProcurementException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class EntryProcurementTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000021';
    private const USER_ID  = '01HZ0000000000000000000022';

    public function testCreateNormalizesCurrencyRateAndEvidence(): void
    {
        $procurement = EntryProcurement::create(
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            supplierInvoice: '  INV-001  ',
            packingList: 'PL-001',
            currency: 'usd',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('2026-11-20 15:30:00'),
            receivedBy: new UserIdValueObject(self::USER_ID),
            evidenceIds: [' ev-1 ', 'ev-1', 'ev-2'],
        );

        self::assertSame('INV-001', $procurement->supplierInvoice());
        self::assertSame('USD', $procurement->currency());
        self::assertSame('1.000000', $procurement->exchangeRate());
        self::assertSame('2026-11-20', $procurement->receivedAt()->format('Y-m-d'));
        self::assertSame(['ev-1', 'ev-2'], $procurement->evidenceIds());
    }

    public function testUpdateReplacesProcurementData(): void
    {
        $procurement = $this->procurement();

        $procurement->update(
            supplierInvoice: 'INV-002',
            packingList: null,
            currency: 'EUR',
            exchangeRate: '1.1',
            receivedAt: new DateTimeImmutable('2026-11-21'),
            receivedBy: new UserIdValueObject(self::USER_ID),
            evidenceIds: ['ev-3'],
            notes: 'Actualizado',
        );

        self::assertSame('INV-002', $procurement->supplierInvoice());
        self::assertSame('EUR', $procurement->currency());
        self::assertSame('1.100000', $procurement->exchangeRate());
        self::assertSame(['ev-3'], $procurement->evidenceIds());
        self::assertSame('Actualizado', $procurement->notes());
    }

    public function testRejectsFutureReceivedAt(): void
    {
        $this->expectException(InvalidEntryProcurementException::class);

        $this->procurement(new DateTimeImmutable('+1 day'));
    }

    public function testRejectsZeroExchangeRate(): void
    {
        $this->expectException(InvalidEntryProcurementException::class);

        EntryProcurement::create(
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            supplierInvoice: null,
            packingList: null,
            currency: 'USD',
            exchangeRate: '0',
            receivedAt: new DateTimeImmutable('today'),
            receivedBy: new UserIdValueObject(self::USER_ID),
        );
    }

    public function testRejectsInvalidCurrency(): void
    {
        $this->expectException(InvalidEntryProcurementException::class);

        EntryProcurement::create(
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            supplierInvoice: null,
            packingList: null,
            currency: 'US',
            exchangeRate: '1',
            receivedAt: new DateTimeImmutable('today'),
            receivedBy: new UserIdValueObject(self::USER_ID),
        );
    }

    private function procurement(?DateTimeImmutable $receivedAt = null): EntryProcurement
    {
        return EntryProcurement::create(
            entryId: new EntryIdValueObject(self::ENTRY_ID),
            supplierInvoice: 'INV-001',
            packingList: 'PL-001',
            currency: 'USD',
            exchangeRate: '1',
            receivedAt: $receivedAt ?? new DateTimeImmutable('2026-11-20'),
            receivedBy: new UserIdValueObject(self::USER_ID),
        );
    }
}
