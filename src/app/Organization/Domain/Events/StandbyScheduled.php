<?php

declare(strict_types=1);

namespace App\Organization\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando se agenda un StandbyPeriod para un empleado.
 */
final class StandbyScheduled extends DomainEvent
{
    public function __construct(
        public readonly string $periodId,
        public readonly string $employeeId,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly ?string $notes = null,
    ) {
        parent::__construct();
    }
}
