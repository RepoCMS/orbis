<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SendPurchaseOrder;

use DateTimeImmutable;

final readonly class SendPurchaseOrderCommand
{
    public function __construct(
        public string $id,
        public ?DateTimeImmutable $sentAt = null,
    ) {
    }
}
