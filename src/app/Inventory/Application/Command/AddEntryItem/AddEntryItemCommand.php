<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\AddEntryItem;

use App\Inventory\Domain\Enums\EntryItemCondition;

final readonly class AddEntryItemCommand
{
    /**
     * @param string[]|null $serialNumbers
     */
    public function __construct(
        public string $entryId,
        public string $productId,
        public string $locationId,
        public ?string $serialNumber,
        public ?array $serialNumbers,
        public int $quantity,
        public ?string $purchaseOrderItemId,
        public ?string $unitCost = null,
        public EntryItemCondition $condition = EntryItemCondition::GOOD,
        public ?string $notes = null,
    ) {
    }
}
