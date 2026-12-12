<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

final class RepairLimitReached extends DomainEvent
{
    public function __construct(
        public readonly string $partInstanceId,
        public readonly int $reconditionCount,
        public readonly int $maxReconditionSnapshot,
        public readonly ?string $ticketId = null,
    ) {
        parent::__construct();
    }
}
