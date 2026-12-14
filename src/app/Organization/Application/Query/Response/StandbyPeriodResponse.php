<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\Response;

use App\Organization\Domain\Entities\StandbyPeriod;

final readonly class StandbyPeriodResponse
{
    public function __construct(
        public string $id,
        public string $employeeId,
        public string $status,
        public string $statusLabel,
        public bool $isActive,
        public string $startedAt,
        public string $endedAt,
        public int $days,
        public ?string $notes,
    ) {
    }

    public static function fromEntity(StandbyPeriod $period): self
    {
        return new self(
            id: (string) $period->id(),
            employeeId: (string) $period->employeeId(),
            status: $period->status()->value,
            statusLabel: $period->status()->label(),
            isActive: $period->status()->isActive(),
            startedAt: $period->startDate()->format('Y-m-d'),
            endedAt: $period->endDate()->format('Y-m-d'),
            days: $period->days(),
            notes: $period->notes(),
        );
    }
}
