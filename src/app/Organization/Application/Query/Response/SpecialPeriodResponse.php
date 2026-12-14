<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\Response;

use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;

final readonly class SpecialPeriodResponse
{
    public function __construct(
        public string  $id,
        public string  $type,
        public string  $typeLabel,
        public string  $status,
        public string  $statusLabel,
        public bool    $isActive,
        public string  $startedAt,
        public string  $endedAt,
        public int     $days,
        public ?string $notes = null,
        public ?string $reason = null,
    ) {
    }

    public static function fromVacationPeriod(VacationPeriod $period): self
    {
        return new self(
            id:          (string) $period->id(),
            type:        'vacation',
            typeLabel:   'Vacaciones',
            status:      $period->status()->value,
            statusLabel: $period->status()->label(),
            isActive:    $period->status()->isActive(),
            startedAt:   $period->startDate()->format('Y-m-d'),
            endedAt:     $period->endDate()->format('Y-m-d'),
            days:        $period->days(),
        );
    }

    public static function fromStandbyPeriod(StandbyPeriod $period): self
    {
        return new self(
            id:          (string) $period->id(),
            type:        'standby',
            typeLabel:   'Standby',
            status:      $period->status()->value,
            statusLabel: $period->status()->label(),
            isActive:    $period->status()->isActive(),
            startedAt:   $period->startDate()->format('Y-m-d'),
            endedAt:     $period->endDate()->format('Y-m-d'),
            days:        $period->days(),
            notes:       $period->notes(),
        );
    }

    public static function fromSpecialPermit(SpecialPermitRequest $request): self
    {
        $status = $request->status();

        return new self(
            id:          (string) $request->id(),
            type:        'permit',
            typeLabel:   'Permiso (' . $request->type()->label() . ')',
            status:      $status->value,
            statusLabel: $status->label(),
            isActive:    $status === SpecialPermitRequestStatus::PENDING
                || $status === SpecialPermitRequestStatus::APPROVED,
            startedAt:   $request->startDate()->format('Y-m-d'),
            endedAt:     $request->endDate()->format('Y-m-d'),
            days:        $request->days(),
            reason:      $request->reason(),
        );
    }
}
