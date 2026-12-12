<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

final class PartInstalled extends DomainEvent
{
    public function __construct(
        public readonly string $partInstanceId,
        public readonly string $installationId,
        public readonly string $terminalAssignmentId,
        public readonly string $modulePath,
        public readonly ?string $positionCode,
        public readonly ?string $ticketId,
        public readonly string $actorId,
    ) {
        parent::__construct();
    }
}
