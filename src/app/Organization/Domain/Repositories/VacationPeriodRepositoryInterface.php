<?php

declare(strict_types=1);

namespace App\Organization\Domain\Repositories;

use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use DateTimeImmutable;

interface VacationPeriodRepositoryInterface
{
    public function findById(VacationPeriodIdValueObject $id): ?VacationPeriod;

    /** @return VacationPeriod[] */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array;

    public function findActiveByEmployeeId(EmployeeIdValueObject $employeeId, DateTimeImmutable $on): ?VacationPeriod;

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?VacationPeriod;

    /** @return VacationPeriod[] */
    public function findDueToStart(DateTimeImmutable $on): array;

    /** @return VacationPeriod[] */
    public function findDueToEnd(DateTimeImmutable $on): array;

    public function save(VacationPeriod $period): void;

    public function delete(VacationPeriodIdValueObject $id): void;
}
