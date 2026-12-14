<?php

declare(strict_types=1);

namespace App\Organization\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando un VacationPeriod finaliza (job diario o completado manual).
 */
final class VacationPeriodCompleted extends DomainEvent
{
    public function __construct(
        public readonly string $periodId,
        public readonly string $employeeId,
        public readonly string $startDate,
        public readonly string $endDate,
        public readonly string $status,
    ) {
        parent::__construct();
    }
}
