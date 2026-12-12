<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando una pieza serializada completa su reparación.
 */
final class PartRepaired extends DomainEvent
{
    public function __construct(
        public readonly ?string $serializedStockId = null,
        public readonly ?string $partInstanceId = null,
        public readonly ?string $partNumberRevisionId = null,
        public readonly ?string $repairId = null,
        public readonly ?string $technicianId = null,
        public readonly ?string $actorId = null,
        public readonly ?string $ticketId = null,
    ) {
        parent::__construct();
    }
}
