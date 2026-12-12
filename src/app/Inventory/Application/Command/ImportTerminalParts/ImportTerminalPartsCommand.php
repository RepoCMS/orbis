<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\ImportTerminalParts;

final readonly class ImportTerminalPartsCommand
{
    public function __construct(
        public string $filePath,
        public string $actorId,
        public bool $dryRun = false,
    ) {
    }
}
