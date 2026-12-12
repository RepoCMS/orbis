<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\EntryProcurement;

final readonly class EntryProcurementResponse
{
    /**
     * @param string[] $evidenceIds
     */
    public function __construct(
        public string $entryId,
        public ?string $supplierInvoice,
        public ?string $packingList,
        public string $currency,
        public string $exchangeRate,
        public string $receivedAt,
        public string $receivedBy,
        public array $evidenceIds,
        public ?string $notes,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(EntryProcurement $procurement): self
    {
        return new self(
            entryId:         (string) $procurement->entryId(),
            supplierInvoice: $procurement->supplierInvoice(),
            packingList:     $procurement->packingList(),
            currency:        $procurement->currency(),
            exchangeRate:    $procurement->exchangeRate(),
            receivedAt:      $procurement->receivedAt()->format('Y-m-d'),
            receivedBy:      (string) $procurement->receivedBy(),
            evidenceIds:     $procurement->evidenceIds(),
            notes:           $procurement->notes(),
            createdAt:       $procurement->createdAt()->format('Y-m-d H:i:s'),
            updatedAt:       $procurement->updatedAt()->format('Y-m-d H:i:s'),
        );
    }
}
