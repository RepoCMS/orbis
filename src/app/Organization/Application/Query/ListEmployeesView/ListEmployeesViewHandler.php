<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListEmployeesView;

use App\Identity\Application\Query\ListUsers\ListUsersHandler;
use App\Identity\Application\Query\ListUsers\ListUsersQuery;
use App\Organization\Application\Query\ListEmployees\ListEmployeesHandler;
use App\Organization\Application\Query\ListEmployees\ListEmployeesQuery;

final readonly class ListEmployeesViewHandler
{
    public function __construct(
        private ListEmployeesHandler $listEmployees,
        private ListUsersHandler $listUsers,
    ) {
    }

    public function __invoke(ListEmployeesViewQuery $query): ListEmployeesViewResult
    {
        $employees = ($this->listEmployees)(new ListEmployeesQuery())->items;

        $usernamesById = [];
        foreach (($this->listUsers)(new ListUsersQuery()) as $user) {
            $usernamesById[$user->id] = $user->username;
        }

        return new ListEmployeesViewResult(
            employees: $employees,
            usernamesById: $usernamesById,
        );
    }
}
