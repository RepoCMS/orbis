<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CreateEmployee;

use App\Identity\Application\Command\RegisterUser\RegisterUserCommand;
use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\EmploymentPeriod;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Events\EmployeeCreated;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\EmploymentPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\EmploymentPeriodIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CreateEmployeeHandler
{
    public function __construct(
        private EmployeeRepositoryInterface $employeeRepository,
        private EmploymentPeriodRepositoryInterface $employmentPeriodRepository,
        private RegisterUserHandler $registerUser,
        private TransactionManagerInterface $transactionManager,
        private IdGeneratorInterface $idGenerator,
        private DomainEventPublisherInterface $publisher,
    ) {
    }

    public function __invoke(CreateEmployeeCommand $command): string
    {
        $hiredAt = \DateTimeImmutable::createFromFormat('Y-m-d', $command->hiredAt)
            ?: throw new \InvalidArgumentException('Fecha de contratación inválida: ' . $command->hiredAt);

        $this->transactionManager->begin();

        try {
            $userId = ($this->registerUser)(new RegisterUserCommand(
                username:    $command->username,
                rawPassword: $command->rawPassword,
                roleId:      $command->roleId,
            ));

            $id = $this->idGenerator->generate();

            $employee = Employee::register(
                id:                   new EmployeeIdValueObject($id),
                identificationNumber: new EmployeeIdentificationNumberValueObject($command->identificationNumber),
                firstName:            $command->firstName,
                lastName:             $command->lastName,
                email:                new EmployeeEmailValueObject($command->email),
                phoneNumber:          $command->phoneNumber,
                hiredAt:              $hiredAt,
                userId:               new UserIdValueObject($userId),
                profile:              EmployeeProfile::from($command->profile),
            );

            $this->employeeRepository->save($employee);

            // G-07: create EmploymentPeriod on hire (startedAt = hiredAt)
            $period = EmploymentPeriod::start(
                new EmploymentPeriodIdValueObject($this->idGenerator->generate()),
                new EmployeeIdValueObject($id),
                $hiredAt,
            );
            $this->employmentPeriodRepository->save($period);

            $this->publisher->publish(new EmployeeCreated(
                employeeId: $id,
                firstName:  $command->firstName,
                lastName:   $command->lastName,
                email:      $command->email,
            ));

            $this->transactionManager->commit();

            return $id;
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
