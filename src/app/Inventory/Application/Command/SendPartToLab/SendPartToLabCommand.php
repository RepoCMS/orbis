<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SendPartToLab;

final readonly class SendPartToLabCommand
{
    public function __construct(
        public ?string $partInstanceId,
        public ?string $serializedStockId,
        public string $laboratoryId,
        public string $assignedById,
        public ?string $priority,
        public ?string $notes,
    ) {
    }
}
