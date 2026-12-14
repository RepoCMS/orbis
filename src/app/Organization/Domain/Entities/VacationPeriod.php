<?php

declare(strict_types=1);

namespace App\Organization\Domain\Entities;

use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Exceptions\VacationPeriodException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use DateTimeImmutable;

/**
 * Periodo de vacaciones planificado de un empleado.
 *
 * Se crea únicamente al aprobar una VacationRequest (BR-03).
 * Mientras está IN_PROGRESS, el empleado pasa a ON_VACATION (BR-07).
 * Granularidad por día completo (BR-02).
 */
final class VacationPeriod
{
    private VacationPeriodStatus $status;

    private function __construct(
        private VacationPeriodIdValueObject $id,
        private EmployeeIdValueObject $employeeId,
        private DateTimeImmutable $startDate,
        private DateTimeImmutable $endDate,
    ) {
        $this->assertValidRange($startDate, $endDate);

        $this->status = $startDate <= new DateTimeImmutable('today')
            ? VacationPeriodStatus::IN_PROGRESS
            : VacationPeriodStatus::SCHEDULED;
    }

    public static function schedule(
        VacationPeriodIdValueObject $id,
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): self {
        return new self($id, $employeeId, $startDate, $endDate);
    }

    public function begin(): void
    {
        if ($this->status !== VacationPeriodStatus::SCHEDULED) {
            throw new VacationPeriodException('Solo se puede iniciar un periodo de vacaciones programado.');
        }

        $this->status = VacationPeriodStatus::IN_PROGRESS;
    }

    public function complete(?DateTimeImmutable $actualEndDate = null): void
    {
        if ($this->status !== VacationPeriodStatus::IN_PROGRESS) {
            throw new VacationPeriodException('Solo se puede completar un periodo de vacaciones en curso.');
        }

        if ($actualEndDate !== null) {
            if ($actualEndDate < $this->startDate) {
                throw new VacationPeriodException('La fecha de fin real no puede ser anterior a la fecha de inicio.');
            }

            $this->endDate = $actualEndDate;
        }

        $this->status = VacationPeriodStatus::COMPLETED;
    }

    public function cancel(): void
    {
        if (!$this->status->isActive()) {
            throw new VacationPeriodException('No se puede cancelar un periodo de vacaciones completado o cancelado.');
        }

        $this->status = VacationPeriodStatus::CANCELLED;
    }

    public function overlaps(DateTimeImmutable $startDate, DateTimeImmutable $endDate): bool
    {
        return $startDate <= $this->endDate && $endDate >= $this->startDate;
    }

    public function days(): int
    {
        return (int) $this->startDate->diff($this->endDate)->days + 1;
    }

    public function id(): VacationPeriodIdValueObject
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

    public function status(): VacationPeriodStatus
    {
        return $this->status;
    }

    private function assertValidRange(DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        if ($endDate < $startDate) {
            throw new VacationPeriodException('La fecha de fin no puede ser anterior a la fecha de inicio.');
        }
    }
}
