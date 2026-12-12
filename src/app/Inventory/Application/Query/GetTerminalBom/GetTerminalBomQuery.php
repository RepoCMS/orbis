<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalBom;

final readonly class GetTerminalBomQuery
{
    public function __construct(
        public string $terminalAssignmentId,
        public ?string $modulePath = null,
        public ?string $positionCode = null,
        public ?string $asOf = null,
    ) {
    }
}
