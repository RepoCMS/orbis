<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListEmployeeSpecialPeriods;

use App\Organization\Application\Query\Response\SpecialPeriodResponse;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;

final readonly class ListEmployeeSpecialPeriodsHandler
{
    public function __construct(
        private VacationPeriodRepositoryInterface $vacationPeriodRepository,
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
        private SpecialPermitRequestRepositoryInterface $specialPermitRequestRepository,
    ) {
    }

    /** @return SpecialPeriodResponse[] */
    public function __invoke(ListEmployeeSpecialPeriodsQuery $query): array
    {
        $employeeId = new EmployeeIdValueObject($query->employeeId);

        $periods = [];

        foreach ($this->vacationPeriodRepository->findByEmployeeId($employeeId) as $period) {
            $periods[] = SpecialPeriodResponse::fromVacationPeriod($period);
        }

        foreach ($this->standbyPeriodRepository->findByEmployeeId($employeeId) as $period) {
            $periods[] = SpecialPeriodResponse::fromStandbyPeriod($period);
        }

        foreach ($this->specialPermitRequestRepository->findByEmployeeId($employeeId) as $permit) {
            $periods[] = SpecialPeriodResponse::fromSpecialPermit($permit);
        }

        usort(
            $periods,
            static fn (SpecialPeriodResponse $a, SpecialPeriodResponse $b): int
                => [$b->startedAt, $b->id] <=> [$a->startedAt, $a->id],
        );

        return $periods;
    }
}
