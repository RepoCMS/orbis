<?php

declare(strict_types=1);

namespace App\Support\Application\Service;

use App\Client\Domain\Repositories\ContactRepositoryInterface;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;

final readonly class TicketViewScopeResolver
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private ContactRepositoryInterface $contactRepository,
    ) {
    }

    public function resolve(string $userId, bool $hasViewAll): TicketViewScope
    {
        if ($hasViewAll) {
            return new TicketViewScope(viewAll: true);
        }

        $userIdValue = new UserIdValueObject($userId);

        $employee = $this->employeeRepository->findByUserId($userIdValue);
        if ($employee !== null && $employee->status()->isEmployed()) {
            return new TicketViewScope(employeeId: (string) $employee->id());
        }

        $contact = $this->contactRepository->findByUserId($userIdValue);
        if ($contact !== null && $contact->isActive()) {
            return new TicketViewScope(clientId: (string) $contact->clientId());
        }

        return new TicketViewScope();
    }
}
