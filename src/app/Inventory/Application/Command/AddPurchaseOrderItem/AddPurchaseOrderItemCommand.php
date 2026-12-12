<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\AddPurchaseOrderItem;

final readonly class AddPurchaseOrderItemCommand
{
    public function __construct(
        public string $purchaseOrderId,
        public string $productId,
        public int $quantityOrdered,
        public ?string $partNumberRevisionId = null,
        public ?string $description = null,
        public ?string $unitPrice = null,
        public ?string $discount = null,
        public ?string $taxRate = null,
        public ?\DateTimeImmutable $expectedAt = null,
        public ?string $notes = null,
    ) {
    }
}
