<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Query;

use App\Identity\Application\Query\ListUsers\ListUsersHandler;
use App\Identity\Domain\Entities\User;
use App\Identity\Domain\Repositories\UserMfaConfigRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\ValueObjects\HashedPasswordValueObject;
use App\Identity\Domain\ValueObjects\RoleIdValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Identity\Domain\ValueObjects\UsernameValueObject;
use App\Organization\Application\Query\ListEmployees\ListEmployeesHandler;
use App\Organization\Application\Query\ListEmployeesView\ListEmployeesViewHandler;
use App\Organization\Application\Query\ListEmployeesView\ListEmployeesViewQuery;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use PHPUnit\Framework\TestCase;

final class ListEmployeesViewHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01JARZ3NDEKTSV4RRFFQ69G5FV';
    private const USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const ROLE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FA1';

    public function testComposesEmployeesWithLinkedUsernames(): void
    {
        $employee = Employee::register(
            id: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            identificationNumber: new EmployeeIdentificationNumberValueObject('1710034065'),
            firstName: 'Juan Carlos',
            lastName: 'Pérez García',
            email: new EmployeeEmailValueObject('juan.perez@example.com'),
            phoneNumber: '0998765432',
            hiredAt: new \DateTimeImmutable('2023-01-15'),
            userId: new UserIdValueObject(self::USER_ID),
            profile: EmployeeProfile::TECHNICIAN,
        );

        $user = User::register(
            new UserIdValueObject(self::USER_ID),
            new UsernameValueObject('juan.perez'),
            new HashedPasswordValueObject('$2y$12$hash'),
            new RoleIdValueObject(self::ROLE_ID),
        );

        $employeeRepository = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepository->method('findByFilters')->willReturn([$employee]);
        $employeeRepository->method('countByFilters')->willReturn(1);

        $userRepository = $this->createMock(UserRepositoryInterface::class);
        $userRepository->method('findAll')->willReturn([$user]);

        $mfaRepository = $this->createMock(UserMfaConfigRepositoryInterface::class);
        $mfaRepository->method('findByUserId')->willReturn(null);

        $handler = new ListEmployeesViewHandler(
            new ListEmployeesHandler($employeeRepository),
            new ListUsersHandler($userRepository, $mfaRepository),
        );

        $result = ($handler)(new ListEmployeesViewQuery());

        self::assertCount(1, $result->employees);
        self::assertSame(self::EMPLOYEE_ID, $result->employees[0]->id);
        self::assertSame(self::USER_ID, $result->employees[0]->userId);
        self::assertSame([self::USER_ID => 'juan.perez'], $result->usernamesById);
    }
}
