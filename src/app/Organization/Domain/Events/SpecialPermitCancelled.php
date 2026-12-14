<?php

declare(strict_types=1);

namespace App\Organization\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando se cancela una solicitud de permiso especial.
 */
final class SpecialPermitCancelled extends DomainEvent
{
    public function __construct(
        public readonly string $requestId,
        public readonly string $employeeId,
        public readonly string $type,
        public readonly string $startDate,
        public readonly string $endDate,
    ) {
        parent::__construct();
    }
}
