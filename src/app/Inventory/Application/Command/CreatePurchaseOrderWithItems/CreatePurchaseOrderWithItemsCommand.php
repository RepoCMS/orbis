<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreatePurchaseOrderWithItems;

final readonly class CreatePurchaseOrderWithItemsCommand
{
    /**
     * @param array<int, array{productId: string, quantityOrdered: int, partNumberRevisionId?: ?string, description?: ?string, unitPrice?: ?string, discount?: ?string, taxRate?: ?string, expectedAt?: ?\DateTimeImmutable, notes?: ?string}> $items
     */
    public function __construct(
        public string $reference,
        public string $supplierId,
        public string $createdBy,
        public ?string $notes = null,
        public string $currency = 'USD',
        public ?string $exchangeRate = null,
        public ?string $externalReference = null,
        public ?string $incoterm = null,
        public ?\DateTimeImmutable $expectedAt = null,
        public array $items = [],
    ) {
    }
}
