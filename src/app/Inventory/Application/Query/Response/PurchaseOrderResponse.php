<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Enums\PurchaseOrderStatus;

final readonly class PurchaseOrderResponse
{
    public function __construct(
        public string $id,
        public string $reference,
        public ?string $supplierId,
        public ?string $externalReference,
        public string $currency,
        public ?string $exchangeRate,
        public ?string $incoterm,
        public string $status,
        public string $statusLabel,
        public ?string $notes,
        public string $createdBy,
        public string $createdAt,
        public ?string $orderedAt,
        public ?string $expectedAt,
        public ?string $sentAt,
        public ?string $closedAt,
    ) {
    }

    public static function fromEntity(PurchaseOrder $po): self
    {
        $statusLabel = match ($po->status()) {
            PurchaseOrderStatus::DRAFT => 'Borrador',
            PurchaseOrderStatus::OPEN => 'Abierta',
            PurchaseOrderStatus::PARTIAL => 'Parcial',
            PurchaseOrderStatus::COMPLETED => 'Completada',
            PurchaseOrderStatus::CLOSED => 'Cerrada',
            PurchaseOrderStatus::CANCELLED => 'Cancelada',
        };

        return new self(
            id: (string) $po->id(),
            reference: $po->reference(),
            supplierId: $po->supplierId() !== null ? (string) $po->supplierId() : null,
            externalReference: $po->externalReference(),
            currency: $po->currency(),
            exchangeRate: $po->exchangeRate(),
            incoterm: $po->incoterm(),
            status: $po->status()->value,
            statusLabel: $statusLabel,
            notes: $po->notes(),
            createdBy: (string) $po->createdBy(),
            createdAt: $po->createdAt()->format('Y-m-d H:i:s'),
            orderedAt: $po->orderedAt()?->format('Y-m-d H:i:s'),
            expectedAt: $po->expectedAt()?->format('Y-m-d H:i:s'),
            sentAt: $po->sentAt()?->format('Y-m-d H:i:s'),
            closedAt: $po->closedAt()?->format('Y-m-d H:i:s'),
        );
    }
}
