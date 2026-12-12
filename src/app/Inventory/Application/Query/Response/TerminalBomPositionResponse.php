<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class TerminalBomPositionResponse
{
    public function __construct(
        public ?string $modulePath,
        public ?string $positionCode,
        public string $partProductId,
        public ?string $partNumber,
        public ?string $partLabel,
        public int $expectedQuantity,
        public bool $optional,
        public ?string $installedPartInstanceId,
        public ?string $installedSerial,
        public string $status,
    ) {
    }
}
