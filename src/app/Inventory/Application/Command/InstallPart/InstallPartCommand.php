<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\InstallPart;

final readonly class InstallPartCommand
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $partInstanceId,
        public string $terminalAssignmentId,
        public ?string $moduleNodeId,
        public string $modulePath,
        public ?string $positionCode,
        public string $source,
        public ?string $ticketId,
        public string $installedBy,
        public ?string $installedAt,
        public ?string $partNumberSnapshot,
        public ?string $partSerialSnapshot,
        public array $evidenceIds,
    ) {
    }
}
