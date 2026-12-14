<?php

declare(strict_types=1);

namespace App\Organization\Domain\Repositories;

use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use DateTimeImmutable;

interface StandbyPeriodRepositoryInterface
{
    public function findById(StandbyPeriodIdValueObject $id): ?StandbyPeriod;

    /** @return StandbyPeriod[] */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array;

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?StandbyPeriod;

    public function findActiveByEmployeeId(EmployeeIdValueObject $employeeId, DateTimeImmutable $on): ?StandbyPeriod;

    /** @return StandbyPeriod[] */
    public function findDueToStart(DateTimeImmutable $on): array;

    /** @return StandbyPeriod[] */
    public function findDueToEnd(DateTimeImmutable $on): array;

    public function save(StandbyPeriod $period): void;

    public function delete(StandbyPeriodIdValueObject $id): void;
}
