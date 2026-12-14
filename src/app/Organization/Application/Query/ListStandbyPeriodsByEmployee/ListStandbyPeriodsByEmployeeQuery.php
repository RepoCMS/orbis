<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListStandbyPeriodsByEmployee;

final readonly class ListStandbyPeriodsByEmployeeQuery
{
    public function __construct(
        public string $employeeId,
    ) {
    }
}
