<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Enums\BomSource;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ModelBomLineTest extends TestCase
{
    private const LINE_ID    = '01HZ0000000000000000000001';
    private const PRODUCT_ID = '01HZ0000000000000000000002';

    public function testModelScopeRequiresAtmModelId(): void
    {
        $this->expectException(InventoryDomainException::class);

        ModelBomLine::register(
            id: new ModelBomLineIdValueObject(self::LINE_ID),
            scopeType: BomScopeType::MODEL,
            partProductId: new ProductIdValueObject(self::PRODUCT_ID),
            quantity: 1,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
            source: BomSource::MANUAL,
            sourceVersion: 'v1',
        );
    }

    public function testQuantityMustBePositive(): void
    {
        $this->expectException(InventoryDomainException::class);

        ModelBomLine::register(
            id: new ModelBomLineIdValueObject(self::LINE_ID),
            scopeType: BomScopeType::GENERIC,
            partProductId: new ProductIdValueObject(self::PRODUCT_ID),
            quantity: 0,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
            source: BomSource::LEGACY,
        );
    }

    public function testCloseRemovesLineFromEffectiveSet(): void
    {
        $line = ModelBomLine::register(
            id: new ModelBomLineIdValueObject(self::LINE_ID),
            scopeType: BomScopeType::GENERIC,
            partProductId: new ProductIdValueObject(self::PRODUCT_ID),
            quantity: 2,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
            source: BomSource::MANUAL,
            sourceVersion: 'v1',
            positionCode: 'CST1',
        );

        $line->close(new DateTimeImmutable('2026-06-30'));

        self::assertFalse($line->active());
        self::assertFalse($line->isEffectiveAt(new DateTimeImmutable('2026-07-01')));
    }
}
