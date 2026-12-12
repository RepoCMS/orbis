<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PurchaseOrderItem;
use DateTimeInterface;

final readonly class PurchaseOrderItemResponse
{
    public function __construct(
        public string $id,
        public string $purchaseOrderId,
        public string $productId,
        public ?string $partNumberRevisionId,
        public ?string $description,
        public int $quantityOrdered,
        public int $quantityReceived,
        public int $quantityPending,
        public bool $fullyReceived,
        public ?string $unitPrice,
        public ?string $discount,
        public ?string $taxRate,
        public ?string $expectedAt,
        public string $status,
        public ?string $notes,
        public ?string $backorderExpectedAt,
        public ?string $backorderClosedAt,
        public ?string $backorderCloseReason,
    ) {
    }

    public static function fromEntity(PurchaseOrderItem $item): self
    {
        return new self(
            id:                  (string) $item->id(),
            purchaseOrderId:     (string) $item->purchaseOrderId(),
            productId:           (string) $item->productId(),
            partNumberRevisionId: $item->partNumberRevisionId() !== null
                ? (string) $item->partNumberRevisionId()
                : null,
            description:         $item->description(),
            quantityOrdered:     $item->quantityOrdered(),
            quantityReceived:    $item->quantityReceived(),
            quantityPending:     $item->quantityPending(),
            fullyReceived:       $item->isFullyReceived(),
            unitPrice:           $item->unitPrice(),
            discount:            $item->discount(),
            taxRate:             $item->taxRate(),
            expectedAt:          self::formatDate($item->expectedAt()),
            status:              $item->status()->value,
            notes:               $item->notes(),
            backorderExpectedAt: self::formatDate($item->backorderExpectedAt()),
            backorderClosedAt:   self::formatDate($item->backorderClosedAt()),
            backorderCloseReason: $item->backorderCloseReason(),
        );
    }

    private static function formatDate(?DateTimeInterface $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
