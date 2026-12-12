<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure\Service;

use App\Client\Domain\Entities\Contact;
use App\Client\Domain\Repositories\ContactRepositoryInterface;
use App\Client\Domain\ValueObjects\ClientIdValueObject;
use App\Client\Domain\ValueObjects\ContactEmailValueObject;
use App\Client\Domain\ValueObjects\ContactIdValueObject;
use App\Client\Domain\ValueObjects\ContactPhoneNumberValueObject;
use App\Client\Domain\ValueObjects\ContactRoleValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Identity\Infrastructure\Service\CrossBcUserByEmailResolver;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use PHPUnit\Framework\TestCase;

final class CrossBcUserByEmailResolverTest extends TestCase
{
    private const USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const OTHER_USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAW';

    public function testResolvesEmployeeByEmail(): void
    {
        $employee = Employee::hire(
            new EmployeeIdValueObject('01ARZ3NDEKTSV4RRFFQ69G5FA1'),
            new EmployeeIdentificationNumberValueObject('1710034065'),
            'Admin',
            'Sistema',
            new EmployeeEmailValueObject('admin@example.com'),
            '0999999999',
            new \DateTimeImmutable('2026-01-01'),
            userId: new UserIdValueObject(self::USER_ID),
            profile: EmployeeProfile::ADMINISTRATIVE,
        );

        $employeeRepository = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepository->method('findByEmail')->willReturn($employee);

        $contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $contactRepository->expects($this->never())->method('findByEmail');

        $resolver = new CrossBcUserByEmailResolver($employeeRepository, $contactRepository);

        self::assertSame(self::USER_ID, (string) $resolver->resolveByEmail('admin@example.com'));
    }

    public function testFallsBackToContactByEmail(): void
    {
        $contact = Contact::create(
            new ContactIdValueObject('01ARZ3NDEKTSV4RRFFQ69G5FA2'),
            new ClientIdValueObject('01ARZ3NDEKTSV4RRFFQ69G5FA3'),
            'Juan',
            'Perez',
            new ContactEmailValueObject('juan@example.com'),
            new ContactPhoneNumberValueObject('0999999999'),
            new ContactRoleValueObject('Supervisor'),
            new UserIdValueObject(self::OTHER_USER_ID),
        );

        $employeeRepository = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepository->method('findByEmail')->willReturn(null);

        $contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $contactRepository->method('findByEmail')->willReturn($contact);

        $resolver = new CrossBcUserByEmailResolver($employeeRepository, $contactRepository);

        self::assertSame(self::OTHER_USER_ID, (string) $resolver->resolveByEmail('juan@example.com'));
    }

    public function testReturnsNullWhenEmailIsUnknown(): void
    {
        $employeeRepository = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepository->method('findByEmail')->willReturn(null);

        $contactRepository = $this->createMock(ContactRepositoryInterface::class);
        $contactRepository->method('findByEmail')->willReturn(null);

        $resolver = new CrossBcUserByEmailResolver($employeeRepository, $contactRepository);

        self::assertNull($resolver->resolveByEmail('unknown@example.com'));
    }
}
