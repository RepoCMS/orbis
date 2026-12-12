<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\SoftDeleteEmployee;

use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Application\Exception\TerminationBlockedException;
use App\Organization\Application\Service\TerminationVerificationServiceInterface;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Events\EmployeeDeleted;
use App\Organization\Domain\Exceptions\EmployeeStatusException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Shared\Domain\Event\DomainEventPublisherInterface;

final readonly class SoftDeleteEmployeeHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private UserRepositoryInterface $userRepository,
        private DomainEventPublisherInterface $publisher,
        private TerminationVerificationServiceInterface $terminationVerification,
    ) {
    }

    public function __invoke(SoftDeleteEmployeeCommand $command): void
    {
        $employeeId = new EmployeeIdValueObject($command->employeeId);
        $employee = $this->employeeRepository->findById($employeeId)
            ?? throw EmployeeNotFoundException::withId($command->employeeId);

        if ($employee->status() !== EmployeeStatus::INACTIVE) {
            throw new EmployeeStatusException(
                'Solo se puede eliminar lógicamente un empleado inactivo. Desactívalo primero.'
            );
        }

        $pendingItems = $this->terminationVerification->findBlockingItems($employeeId);
        if (!empty($pendingItems)) {
            throw TerminationBlockedException::withPendingItems($pendingItems);
        }

        $userId = $employee->userId() !== null ? (string) $employee->userId() : null;

        if ($userId !== null) {
            $user = $this->userRepository->findById(new UserIdValueObject($userId));
            $employee->unlinkUser();
            if ($user !== null) {
                $user->unlinkEmployee();
                $user->softDelete();
                $this->userRepository->save($user);
            }
        }

        $employee->softDelete();

        $this->employeeRepository->save($employee);

        $this->publisher->publish(new EmployeeDeleted(
            employeeId: $command->employeeId,
            userId:     $userId,
        ));
    }
}
