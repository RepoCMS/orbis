<?php

declare(strict_types=1);

namespace App\Organization\Domain\Entities;

use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use DateTimeImmutable;

/**
 * Solicitud de permiso especial (médico, personal, otro).
 *
 * Workflow (BR-09):
 *   PENDING → APPROVED / REJECTED / CANCELLED
 *
 * No cambia Employee.status (BR-07). Una vez aprobada es inmutable (BR-11).
 * Granularidad por día completo (BR-02).
 */
final class SpecialPermitRequest
{
    private DateTimeImmutable $createdAt;
    private ?DateTimeImmutable $reviewedAt = null;
    private ?DateTimeImmutable $updatedAt = null;

    private function __construct(
        private SpecialPermitRequestIdValueObject $id,
        private EmployeeIdValueObject $employeeId,
        private SpecialPermitType $type,
        private DateTimeImmutable $startDate,
        private DateTimeImmutable $endDate,
        private string $reason,
        private SpecialPermitRequestStatus $status = SpecialPermitRequestStatus::PENDING,
        private ?EmployeeIdValueObject $requestedBy = null,
        private ?EmployeeIdValueObject $reviewedBy = null,
        private ?string $rejectionReason = null,
    ) {
        if ($endDate < $startDate) {
            throw new SpecialPermitRequestException('La fecha de fin no puede ser anterior a la fecha de inicio.');
        }

        if (trim($reason) === '') {
            throw new SpecialPermitRequestException('El motivo del permiso no puede estar vacío.');
        }

        $this->createdAt = new DateTimeImmutable();
    }

    public static function request(
        SpecialPermitRequestIdValueObject $id,
        EmployeeIdValueObject $employeeId,
        SpecialPermitType $type,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
        string $reason,
        ?EmployeeIdValueObject $requestedBy = null,
    ): self {
        return new self(
            $id,
            $employeeId,
            $type,
            $startDate,
            $endDate,
            $reason,
            requestedBy: $requestedBy,
        );
    }

    public function approve(EmployeeIdValueObject $reviewedBy): void
    {
        $this->assertPending('aprobar');
        $this->assertNotRequester($reviewedBy);

        $this->status = SpecialPermitRequestStatus::APPROVED;
        $this->reviewedBy = $reviewedBy;
        $this->reviewedAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function reject(EmployeeIdValueObject $reviewedBy, string $reason): void
    {
        $this->assertPending('rechazar');
        $this->assertNotRequester($reviewedBy);

        if (trim($reason) === '') {
            throw new SpecialPermitRequestException('El motivo de rechazo no puede estar vacío.');
        }

        $this->status = SpecialPermitRequestStatus::REJECTED;
        $this->reviewedBy = $reviewedBy;
        $this->rejectionReason = $reason;
        $this->reviewedAt = new DateTimeImmutable();
        $this->updatedAt = new DateTimeImmutable();
    }

    public function cancel(): void
    {
        $this->assertPending('cancelar');

        $this->status = SpecialPermitRequestStatus::CANCELLED;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function overlaps(DateTimeImmutable $startDate, DateTimeImmutable $endDate): bool
    {
        return $startDate <= $this->endDate && $endDate >= $this->startDate;
    }

    public function days(): int
    {
        return (int) $this->startDate->diff($this->endDate)->days + 1;
    }

    public function id(): SpecialPermitRequestIdValueObject
    {
        return $this->id;
    }

    public function employeeId(): EmployeeIdValueObject
    {
        return $this->employeeId;
    }

    public function type(): SpecialPermitType
    {
        return $this->type;
    }

    public function startDate(): DateTimeImmutable
    {
        return $this->startDate;
    }

    public function endDate(): DateTimeImmutable
    {
        return $this->endDate;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function status(): SpecialPermitRequestStatus
    {
        return $this->status;
    }

    public function requestedBy(): ?EmployeeIdValueObject
    {
        return $this->requestedBy;
    }

    public function reviewedBy(): ?EmployeeIdValueObject
    {
        return $this->reviewedBy;
    }

    public function rejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function reviewedAt(): ?DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function assertPending(string $action): void
    {
        if (!$this->status->isPending()) {
            throw new SpecialPermitRequestException(
                sprintf('Solo se puede %s una solicitud pendiente.', $action)
            );
        }
    }

    private function assertNotRequester(EmployeeIdValueObject $reviewedBy): void
    {
        $requester = $this->requestedBy ?? $this->employeeId;

        if ((string) $reviewedBy === (string) $requester) {
            throw new SpecialPermitRequestException('El solicitante no puede revisar su propia solicitud.');
        }
    }
}
