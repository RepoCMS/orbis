<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Domain\Entities\Role;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\Service\PasswordHasherInterface;
use App\Identity\Domain\ValueObjects\HashedPasswordValueObject;
use App\Identity\Domain\ValueObjects\RoleIdValueObject;
use App\Identity\Domain\ValueObjects\RoleNameValueObject;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Organization\Application\Command\CreateEmployee\CreateEmployeeCommand;
use App\Organization\Application\Command\CreateEmployee\CreateEmployeeHandler;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\EmploymentPeriod;
use App\Organization\Domain\Enums\EmployeeStatus;
use App\Organization\Domain\Events\EmployeeCreated;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\EmploymentPeriodRepositoryInterface;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class CreateEmployeeHandlerTest extends TestCase
{
    private const GENERATED_ID  = '01JARZ3NDEKTSV4RRFFQ69G5FV';
    private const PERIOD_ID     = '01PR0PR0PR0PR0PR0PR0PR0PR0';
    private const USER_ID       = '01ARZ3NDEKTSV4RRFFQ69G5CAV';
    private const ROLE_ID       = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const ID_NUMBER     = '1710034065';
    private const FIRST_NAME    = 'Juan Carlos';
    private const LAST_NAME     = 'Pérez García';
    private const EMAIL         = 'juan.perez@example.com';
    private const PHONE         = '0998765432';
    private const HIRED_AT      = '2024-01-15';
    private const PROFILE       = 'technician';

    private function makeRegisterUserHandler(): RegisterUserHandler
    {
        $userRepo = $this->createMock(UserRepositoryInterface::class);
        $userRepo->method('findByUsername')->willReturn(null);

        $roleRepo = $this->createMock(RoleRepositoryInterface::class);
        $roleRepo->method('findById')->willReturn(Role::create(
            new RoleIdValueObject(self::ROLE_ID),
            new RoleNameValueObject('Técnico'),
            new RoleSlugValueObject('technician'),
        ));

        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->method('hash')->willReturn(new HashedPasswordValueObject('$2y$10$hashedpassword'));

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::USER_ID);

        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        return new RegisterUserHandler($userRepo, $roleRepo, $hasher, $idGenerator, $publisher);
    }

    private function makeCommand(string $hiredAt = self::HIRED_AT, string $identification = self::ID_NUMBER, string $email = self::EMAIL): CreateEmployeeCommand
    {
        return new CreateEmployeeCommand(
            identificationNumber: $identification,
            firstName:            self::FIRST_NAME,
            lastName:             self::LAST_NAME,
            email:                $email,
            phoneNumber:          self::PHONE,
            hiredAt:              $hiredAt,
            username:             'juan.perez',
            rawPassword:          'Secret123!',
            roleId:               self::ROLE_ID,
            profile:              self::PROFILE,
        );
    }

    public function testCreatesEmployeeSuccessfully(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employmentPeriodRepo = $this->createMock(EmploymentPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);

        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::GENERATED_ID, self::PERIOD_ID);

        $savedEmployee = null;
        $employeeRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Employee $e) use (&$savedEmployee): void {
                $savedEmployee = $e;
            });

        $employmentPeriodRepo->expects($this->once())
            ->method('save')
            ->with($this->isInstanceOf(EmploymentPeriod::class));

        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(EmployeeCreated::class));

        $handler = new CreateEmployeeHandler(
            $employeeRepo,
            $employmentPeriodRepo,
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
            $publisher,
        );

        $result = ($handler)($this->makeCommand());

        self::assertSame(self::GENERATED_ID, $result);
        self::assertNotNull($savedEmployee);
        self::assertSame(self::FIRST_NAME, $savedEmployee->firstName());
        self::assertSame(self::LAST_NAME, $savedEmployee->lastName());
        self::assertSame(self::EMAIL, (string) $savedEmployee->email());
        self::assertSame(self::PHONE, (string) $savedEmployee->phoneNumber());
        self::assertSame(self::USER_ID, (string) $savedEmployee->userId());
        self::assertTrue($savedEmployee->isTechnician());
    }

    public function testThrowsWhenInvalidDateFormat(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employmentPeriodRepo = $this->createMock(EmploymentPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);

        $transactionManager->expects($this->never())->method('begin');

        $handler = new CreateEmployeeHandler(
            $employeeRepo,
            $employmentPeriodRepo,
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
            $publisher,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Fecha de contratación inválida');

        ($handler)($this->makeCommand(hiredAt: 'not-a-date'));
    }

    public function testThrowsWhenIdentificationNumberIsEmpty(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employmentPeriodRepo = $this->createMock(EmploymentPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);

        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('rollback');

        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::GENERATED_ID, self::PERIOD_ID);

        $handler = new CreateEmployeeHandler(
            $employeeRepo,
            $employmentPeriodRepo,
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
            $publisher,
        );

        $this->expectException(\App\Organization\Domain\Exceptions\EmployeeIdentificationNumberException::class);
        $this->expectExceptionMessage('El número de identificación no puede estar vacío.');

        ($handler)($this->makeCommand(identification: ''));
    }

    public function testThrowsWhenEmailIsInvalid(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employmentPeriodRepo = $this->createMock(EmploymentPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);

        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('rollback');

        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::GENERATED_ID, self::PERIOD_ID);

        $handler = new CreateEmployeeHandler(
            $employeeRepo,
            $employmentPeriodRepo,
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
            $publisher,
        );

        $this->expectException(\App\Organization\Domain\Exceptions\EmployeeEmailException::class);
        $this->expectExceptionMessage('Formato de correo electrónico inválido.');

        ($handler)($this->makeCommand(email: 'not-an-email'));
    }

    public function testCreatesEmployeeWithUserAccess(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employmentPeriodRepo = $this->createMock(EmploymentPeriodRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);

        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::GENERATED_ID, self::PERIOD_ID);

        $savedEmployee = null;
        $employeeRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Employee $e) use (&$savedEmployee): void {
                $savedEmployee = $e;
            });

        $employmentPeriodRepo->expects($this->once())
            ->method('save')
            ->with($this->isInstanceOf(EmploymentPeriod::class));

        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(EmployeeCreated::class));

        $handler = new CreateEmployeeHandler(
            $employeeRepo,
            $employmentPeriodRepo,
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
            $publisher,
        );

        $result = ($handler)($this->makeCommand());

        self::assertSame(self::GENERATED_ID, $result);
        self::assertNotNull($savedEmployee);
        self::assertSame(EmployeeStatus::ACTIVE, $savedEmployee->status());
        self::assertNotNull($savedEmployee->userId());
    }
}
