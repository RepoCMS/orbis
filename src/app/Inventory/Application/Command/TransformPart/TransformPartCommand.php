<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\TransformPart;

final readonly class TransformPartCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public ?string $sourcePartInstanceId,
        public ?string $serializedStockId,
        public string $laboratoryId,
        public ?string $newProductId,
        public string $newSerialNumber,
        public string $reason,
        public string $performedById,
        public array $evidenceIds,
        public ?string $approvedBy,
    ) {
    }
}
