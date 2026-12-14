<?php

declare(strict_types=1);

namespace App\Organization\Domain\Entities;

use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Exceptions\StandbyPeriodException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use DateTimeImmutable;

/**
 * Periodo de standby: trabajo planificado en feriado/fin de semana.
 *
 * Se agenda directamente (sin solicitud ni aprobación, BR-05).
 * No cambia Employee.status (BR-07).
 * Granularidad por día completo (BR-02).
 */
final class StandbyPeriod
{
    private StandbyPeriodStatus $status;

    private function __construct(
        private StandbyPeriodIdValueObject $id,
        private EmployeeIdValueObject $employeeId,
        private DateTimeImmutable $startDate,
        private DateTimeImmutable $endDate,
        private ?string $notes,
    ) {
        $this->assertValidRange($startDate, $endDate);

        $this->status = $startDate <= new DateTimeImmutable('today')
            ? StandbyPeriodStatus::IN_PROGRESS
            : StandbyPeriodStatus::SCHEDULED;
    }

    public static function schedule(
        StandbyPeriodIdValueObject $id,
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        ?string $notes = null,
    ): self {
        return new self($id, $employeeId, $startDate, $endDate, $notes);
    }

    public function begin(): void
    {
        if ($this->status !== StandbyPeriodStatus::SCHEDULED) {
            throw new StandbyPeriodException('Solo se puede iniciar un standby programado.');
        }

        $this->status = StandbyPeriodStatus::IN_PROGRESS;
    }

    public function complete(?DateTimeImmutable $actualEndDate = null): void
    {
        if ($this->status !== StandbyPeriodStatus::IN_PROGRESS) {
            throw new StandbyPeriodException('Solo se puede completar un standby en curso.');
        }

        if ($actualEndDate !== null) {
            if ($actualEndDate < $this->startDate) {
                throw new StandbyPeriodException('La fecha de fin real no puede ser anterior a la fecha de inicio.');
            }

            $this->endDate = $actualEndDate;
        }

        $this->status = StandbyPeriodStatus::COMPLETED;
    }

    public function cancel(): void
    {
        if (!$this->status->isActive()) {
            throw new StandbyPeriodException('No se puede cancelar un standby completado o cancelado.');
        }

        $this->status = StandbyPeriodStatus::CANCELLED;
    }

    public function overlaps(DateTimeImmutable $startDate, DateTimeImmutable $endDate): bool
    {
        return $startDate <= $this->endDate && $endDate >= $this->startDate;
    }

    public function days(): int
    {
        return (int) $this->startDate->diff($this->endDate)->days + 1;
    }

    public function id(): StandbyPeriodIdValueObject
    {
        return $this->id;
    }

    public function employeeId(): EmployeeIdValueObject
    {
        return $this->employeeId;
    }

    public function startDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function endDate(): DateTimeImmutable
    {
        return $this->endDate;
    }

    public function status(): StandbyPeriodStatus
    {
        return $this->status;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    private function assertValidRange(DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        if ($endDate < $startDate) {
            throw new StandbyPeriodException('La fecha de fin no puede ser anterior a la fecha de inicio.');
        }
    }
}
