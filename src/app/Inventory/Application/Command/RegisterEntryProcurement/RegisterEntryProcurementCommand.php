<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterEntryProcurement;

use DateTimeImmutable;

final readonly class RegisterEntryProcurementCommand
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
        public DateTimeImmutable $receivedAt,
        public ?string $receivedBy,
        public array $evidenceIds = [],
        public ?string $notes = null,
    ) {
    }
}
