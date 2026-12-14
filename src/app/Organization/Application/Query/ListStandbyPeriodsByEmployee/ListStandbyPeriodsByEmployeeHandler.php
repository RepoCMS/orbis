<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListStandbyPeriodsByEmployee;

use App\Organization\Application\Query\Response\StandbyPeriodResponse;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;

final readonly class ListStandbyPeriodsByEmployeeHandler
{
    public function __construct(
        private StandbyPeriodRepositoryInterface $standbyPeriodRepository,
    ) {
    }

    /** @return StandbyPeriodResponse[] */
    public function __invoke(ListStandbyPeriodsByEmployeeQuery $query): array
    {
        $periods = $this->standbyPeriodRepository->findByEmployeeId(
            new EmployeeIdValueObject($query->employeeId),
        );

        return array_map(
            static fn ($period) => StandbyPeriodResponse::fromEntity($period),
            $periods,
        );
    }
}
