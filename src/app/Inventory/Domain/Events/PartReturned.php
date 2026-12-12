<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

final class PartReturned extends DomainEvent
{
    public function __construct(
        public readonly string $partInstanceId,
        public readonly string $returnId,
        public readonly string $destination,
        public readonly ?string $ticketId,
        public readonly string $actorId,
    ) {
        parent::__construct();
    }
}
