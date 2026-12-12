<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartRevision;

final readonly class RegisterPartRevisionCommand
{
    public function __construct(
        public string $productId,
        public string $partNumber,
        public string $revision,
        public string $source,
        public ?string $sourceVersion,
        public string $effectiveFrom,
        public ?string $effectiveTo,
        public ?string $notes,
        public string $actorId,
    ) {
    }
}
