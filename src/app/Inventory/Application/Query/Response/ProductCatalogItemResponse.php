<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class ProductCatalogItemResponse
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public string $description,
        public string $trackingType,
        public string $trackingTypeLabel,
        public ?string $lastPurchasePrice,
        public int $serializedStock,
        public int $nonserializedStock,
        public int $totalStock,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        $trackingType = (string) $row['tracking_type'];

        return new self(
            id:                (string) $row['id'],
            code:              (string) $row['code'],
            name:              (string) $row['name'],
            description:       (string) $row['description'],
            trackingType:      $trackingType,
            trackingTypeLabel: $trackingType === 'serialized' ? 'Serializado' : 'No serializado',
            lastPurchasePrice: $row['last_purchase_price'] !== null ? (string) $row['last_purchase_price'] : null,
            serializedStock:   (int) $row['serialized_stock'],
            nonserializedStock: (int) $row['nonserialized_stock'],
            totalStock:        (int) $row['total_stock'],
        );
    }
}
