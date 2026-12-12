<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\RepairPolicy;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;
use PHPUnit\Framework\TestCase;

final class RepairPolicyTest extends TestCase
{
    private const POLICY_ID  = '01HZ0000000000000000000001';
    private const PRODUCT_ID = '01HZ0000000000000000000002';

    public function testSetRequiresProductOrCategoryExclusively(): void
    {
        $this->expectException(InventoryDomainException::class);

        RepairPolicy::set(
            id: new RepairPolicyIdValueObject(self::POLICY_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            category: 'dispenser',
            maxRepairs: 5,
        );
    }

    public function testSetRequiresAtLeastOneTarget(): void
    {
        $this->expectException(InventoryDomainException::class);

        RepairPolicy::set(
            id: new RepairPolicyIdValueObject(self::POLICY_ID),
            productId: null,
            category: null,
            maxRepairs: 5,
        );
    }

    public function testApprovalThresholdDefaultsToMaxRepairs(): void
    {
        $policy = RepairPolicy::set(
            id: new RepairPolicyIdValueObject(self::POLICY_ID),
            productId: new ProductIdValueObject(self::PRODUCT_ID),
            category: null,
            maxRepairs: 7,
        );

        self::assertSame(7, $policy->maxRepairs());
        self::assertSame(7, $policy->requiresApprovalAfter());
        self::assertTrue($policy->isActive());
    }

    public function testDeactivateRemovesFromActiveSet(): void
    {
        $policy = RepairPolicy::set(
            id: new RepairPolicyIdValueObject(self::POLICY_ID),
            productId: null,
            category: 'dispenser',
            maxRepairs: 3,
        );

        $policy->deactivate();

        self::assertFalse($policy->isActive());
    }
}
