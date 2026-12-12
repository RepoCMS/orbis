<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\RepairSuggestedPart;
use App\Inventory\Domain\Enums\SuggestedPartRole;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairSuggestedPartIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use PHPUnit\Framework\TestCase;

final class RepairSuggestedPartTest extends TestCase
{
    private const SUGGESTED_ID = '01HZ0000000000000000000001';
    private const TEMPLATE_ID  = '01HZ0000000000000000000002';
    private const PRODUCT_ID   = '01HZ0000000000000000000003';

    public function testQuantityMustBePositive(): void
    {
        $this->expectException(InventoryDomainException::class);

        RepairSuggestedPart::register(
            id: new RepairSuggestedPartIdValueObject(self::SUGGESTED_ID),
            repairTemplateId: new RepairTemplateIdValueObject(self::TEMPLATE_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            role: SuggestedPartRole::REQUIRED,
            quantity: 0,
            order: 1,
        );
    }

    public function testUpdateChangesRoleAndQuantity(): void
    {
        $suggested = RepairSuggestedPart::register(
            id: new RepairSuggestedPartIdValueObject(self::SUGGESTED_ID),
            repairTemplateId: new RepairTemplateIdValueObject(self::TEMPLATE_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            role: SuggestedPartRole::OPTIONAL,
            quantity: 1,
            order: 0,
        );

        $suggested->update(SuggestedPartRole::CONSUMABLE, 3, 2, 'Usar dos');

        self::assertSame(SuggestedPartRole::CONSUMABLE, $suggested->role());
        self::assertSame(3, $suggested->quantity());
        self::assertSame('Usar dos', $suggested->notes());
    }
}
