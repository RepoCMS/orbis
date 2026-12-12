<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListEmployeesView;

use App\Organization\Application\Query\Response\EmployeeResponse;

final readonly class ListEmployeesViewResult
{
    /**
     * @param EmployeeResponse[]    $employees
     * @param array<string, string> $usernamesById
     */
    public function __construct(
        public array $employees,
        public array $usernamesById,
    ) {
    }
}
