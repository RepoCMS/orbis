<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PurchaseOrderItemStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PurchaseOrderItemStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_purchase_order_item_status';
    }

    protected function getEnumClass(): string
    {
        return PurchaseOrderItemStatus::class;
    }
}
