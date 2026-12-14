<?php

declare(strict_types=1);

namespace App\Organization\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando un empleado crea una solicitud de permiso especial (PENDING).
 */
final class SpecialPermitRequested extends DomainEvent
{
    public function __construct(
        public readonly string $requestId,
        public readonly string $employeeId,
        public readonly string $type,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly string $reason,
    ) {
        parent::__construct();
    }
}
