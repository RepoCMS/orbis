<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateModelBomLine;

final readonly class UpdateModelBomLineCommand
{
    public function __construct(
        public string $id,
        public string $effectiveTo,
        public string $reason,
        public string $actorId,
    ) {
    }
}
