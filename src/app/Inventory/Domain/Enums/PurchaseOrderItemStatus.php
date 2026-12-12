<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum PurchaseOrderItemStatus: string
{
    case PENDING          = 'pending';
    case PARTIAL          = 'partial';
    case RECEIVED         = 'received';
    case BACKORDER_CLOSED = 'backorder_closed';
}
