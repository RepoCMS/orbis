<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\PartCompatibility;
use App\Inventory\Domain\Enums\PartCompatibilityRelation;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use PHPUnit\Framework\TestCase;

final class PartCompatibilityTest extends TestCase
{
    private const COMPATIBILITY_ID = '01HZ0000000000000000000001';
    private const PRODUCT_ID       = '01HZ0000000000000000000002';

    public function testPartCannotBeCompatibleWithItself(): void
    {
        $this->expectException(InventoryDomainException::class);

        PartCompatibility::register(
            id: new PartCompatibilityIdValueObject(self::COMPATIBILITY_ID),
            partProductId: new ProductIdValueObject(self::PRODUCT_ID),
            compatibleProductId: new ProductIdValueObject(self::PRODUCT_ID),
            relation: PartCompatibilityRelation::INTERCHANGEABLE,
        );
    }

    public function testDeactivateKeepsHistory(): void
    {
        $compatibility = PartCompatibility::register(
            id: new PartCompatibilityIdValueObject(self::COMPATIBILITY_ID),
            partProductId: new ProductIdValueObject(self::PRODUCT_ID),
            compatibleProductId: new ProductIdValueObject('01HZ0000000000000000000003'),
            relation: PartCompatibilityRelation::ALTERNATIVE,
        );

        $compatibility->deactivate();

        self::assertFalse($compatibility->active());
        self::assertSame(PartCompatibilityRelation::ALTERNATIVE, $compatibility->relation());
    }
}
