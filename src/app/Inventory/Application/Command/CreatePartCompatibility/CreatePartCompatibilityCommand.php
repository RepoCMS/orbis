<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreatePartCompatibility;

final readonly class CreatePartCompatibilityCommand
{
    public function __construct(
        public string $partProductId,
        public string $compatibleProductId,
        public string $relation,
        public string $actorId,
        public ?string $notes = null,
    ) {
    }
}
