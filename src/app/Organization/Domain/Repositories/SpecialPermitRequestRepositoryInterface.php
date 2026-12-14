<?php

declare(strict_types=1);

namespace App\Organization\Domain\Repositories;

use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use DateTimeImmutable;

interface SpecialPermitRequestRepositoryInterface
{
    public function findById(SpecialPermitRequestIdValueObject $id): ?SpecialPermitRequest;

    /** @return SpecialPermitRequest[] */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array;

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?SpecialPermitRequest;

    public function save(SpecialPermitRequest $request): void;

    public function delete(SpecialPermitRequestIdValueObject $id): void;
}
