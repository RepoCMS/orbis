<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Enums\PartNumberStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PartNumberRevisionTest extends TestCase
{
    private const REVISION_ID = '01HZ0000000000000000000001';
    private const PRODUCT_ID  = '01HZ0000000000000000000002';

    public function testRegisterRequiresSourceVersionForManualSource(): void
    {
        $this->expectException(InventoryDomainException::class);

        PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partNumber: 'PN-001',
            revision: 'A',
            source: PartNumberSource::MANUAL,
            sourceVersion: null,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
        );
    }

    public function testSupersedeClosesActiveRevision(): void
    {
        $revision = PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partNumber: 'PN-001',
            revision: 'A',
            source: PartNumberSource::LEGACY,
            sourceVersion: null,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
        );

        $revision->supersede(new DateTimeImmutable('2026-06-01'));

        self::assertSame(PartNumberStatus::SUPERSEDED, $revision->status());
        self::assertFalse($revision->isActive());
        self::assertSame('2026-06-01', $revision->effectiveTo()?->format('Y-m-d'));
    }

    public function testManualCannotSupersedeEPartnerRevision(): void
    {
        $revision = PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partNumber: 'PN-001',
            revision: 'A',
            source: PartNumberSource::E_PARTNER,
            sourceVersion: 'v1',
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
        );

        $this->expectException(InventoryDomainException::class);
        $revision->assertCanBeSupersededBy(PartNumberSource::MANUAL);
    }

    public function testEPartnerCanSupersedeManualRevision(): void
    {
        $revision = PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partNumber: 'PN-001',
            revision: 'A',
            source: PartNumberSource::MANUAL,
            sourceVersion: 'manual-1',
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
        );

        $revision->assertCanBeSupersededBy(PartNumberSource::E_PARTNER);
        self::assertTrue($revision->isActive());
    }

    public function testDeprecateIsIdempotent(): void
    {
        $revision = PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject(self::REVISION_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            partNumber: 'PN-001',
            revision: 'A',
            source: PartNumberSource::LEGACY,
            sourceVersion: null,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
        );

        $revision->deprecate(new DateTimeImmutable('2026-03-01'));
        $revision->deprecate(new DateTimeImmutable('2026-04-01'));

        self::assertSame(PartNumberStatus::DEPRECATED, $revision->status());
        self::assertSame('2026-03-01', $revision->effectiveTo()?->format('Y-m-d'));
    }
}
