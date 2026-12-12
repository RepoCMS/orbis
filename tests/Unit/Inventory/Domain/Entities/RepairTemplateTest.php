<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Domain\Entities;

use App\Inventory\Domain\Entities\RepairTemplate;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use PHPUnit\Framework\TestCase;

final class RepairTemplateTest extends TestCase
{
    private const TEMPLATE_ID = '01HZ0000000000000000000001';

    public function testTemplateRequiresAtLeastOneScope(): void
    {
        $this->expectException(InventoryDomainException::class);

        RepairTemplate::register(
            id: new RepairTemplateIdValueObject(self::TEMPLATE_ID),
            code: 'TPL-1',
            name: 'Plantilla',
        );
    }

    public function testTemplateCanBeDeactivated(): void
    {
        $template = RepairTemplate::register(
            id: new RepairTemplateIdValueObject(self::TEMPLATE_ID),
            code: 'TPL-1',
            name: 'Plantilla',
            appliesToProductId: new ProductIdValueObject('01HZ0000000000000000000002'),
        );

        $template->update(active: false);

        self::assertFalse($template->active());
    }
}
