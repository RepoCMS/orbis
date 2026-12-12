<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SupersedePartNumber;

final readonly class SupersedePartNumberCommand
{
    public function __construct(
        public string $productId,
        public string $newPartNumber,
        public string $newRevision,
        public string $source,
        public ?string $sourceVersion,
        public string $effectiveFrom,
        public string $reason,
        public string $actorId,
    ) {
    }
}
