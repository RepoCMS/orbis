<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\ScrapPart;

final readonly class ScrapPartCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $partInstanceId,
        public string $disposition,
        public string $reason,
        public string $actorId,
        public array $evidenceIds,
    ) {
    }
}
