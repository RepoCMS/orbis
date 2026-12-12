<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterTerminalPartBaseline;

final readonly class TerminalBaselineItem
{
    public function __construct(
        public ?string $partInstanceId,
        public ?string $partNumberSnapshot,
        public ?string $partSerialSnapshot,
        public string $modulePath,
        public ?string $positionCode,
        public ?string $source,
        public ?string $status,
        public ?string $moduleNodeId = null,
        public ?string $installedAt = null,
    ) {
    }
}
