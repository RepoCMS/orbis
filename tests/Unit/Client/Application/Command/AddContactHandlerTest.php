<?php

declare(strict_types=1);

namespace App\Tests\Unit\Client\Application\Command;

use App\Client\Application\Command\AddContact\AddContactCommand;
use App\Client\Application\Command\AddContact\AddContactHandler;
use App\Client\Application\Exception\ClientNotFoundException;
use App\Client\Domain\Entities\Client;
use App\Client\Domain\Entities\Contact;
use App\Client\Domain\Enums\ClientStatus;
use App\Client\Domain\Repositories\ClientRepositoryInterface;
use App\Client\Domain\Repositories\ContactRepositoryInterface;
use App\Client\Domain\ValueObjects\ClientIdValueObject;
use App\Client\Domain\ValueObjects\ClientNameValueObject;
use App\Client\Domain\ValueObjects\ClientRucValueObject;
use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Domain\Entities\Role;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\Service\PasswordHasherInterface;
use App\Identity\Domain\ValueObjects\HashedPasswordValueObject;
use App\Identity\Domain\ValueObjects\RoleIdValueObject;
use App\Identity\Domain\ValueObjects\RoleNameValueObject;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class AddContactHandlerTest extends TestCase
{
    private const CLIENT_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const CONTACT_ID = '01ARZ3NDEKTSV4RRFFQ69G5FC1';
    private const USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5CA1';
    private const ROLE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FA1';

    private function makeActiveClient(): Client
    {
        return Client::createForTest(
            new ClientIdValueObject(self::CLIENT_ID),
            new ClientNameValueObject('Test Client'),
            new ClientRucValueObject('1712345675001'),
            'Address',
            ClientStatus::ACTIVE,
        );
    }

    private function makeInactiveClient(): Client
    {
        return Client::createForTest(
            new ClientIdValueObject(self::CLIENT_ID),
            new ClientNameValueObject('Test Client'),
            new ClientRucValueObject('1712345675001'),
            'Address',
            ClientStatus::INACTIVE,
        );
    }

    private function makeRegisterUserHandler(): RegisterUserHandler
    {
        $userRepo = $this->createMock(UserRepositoryInterface::class);
        $userRepo->method('findByUsername')->willReturn(null);

        $roleRepo = $this->createMock(RoleRepositoryInterface::class);
        $roleRepo->method('findById')->willReturn(Role::create(
            new RoleIdValueObject(self::ROLE_ID),
            new RoleNameValueObject('Cliente Portal'),
            new RoleSlugValueObject('client_portal'),
        ));

        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->method('hash')->willReturn(new HashedPasswordValueObject('$2y$10$hashedpassword'));

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::USER_ID);

        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        return new RegisterUserHandler($userRepo, $roleRepo, $hasher, $idGenerator, $publisher);
    }

    private function makeRoleRepository(): RoleRepositoryInterface
    {
        $roleRepo = $this->createMock(RoleRepositoryInterface::class);
        $roleRepo->method('findBySlug')->willReturn(Role::create(
            new RoleIdValueObject(self::ROLE_ID),
            new RoleNameValueObject('Cliente Portal'),
            new RoleSlugValueObject('client_portal'),
        ));

        return $roleRepo;
    }

    public function testAddsContactToActiveClientSuccessfully(): void
    {
        $client = $this->makeActiveClient();

        $clientRepo = $this->createMock(ClientRepositoryInterface::class);
        $clientRepo->method('findById')->willReturn($client);

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::CONTACT_ID);

        $savedContact = null;
        $contactRepo = $this->createMock(ContactRepositoryInterface::class);
        $contactRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Contact $c) use (&$savedContact): void {
                $savedContact = $c;
            });

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $handler = new AddContactHandler(
            $clientRepo,
            $contactRepo,
            $this->makeRoleRepository(),
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
        );
        ($handler)(new AddContactCommand(
            clientId: self::CLIENT_ID,
            firstName: 'Juan',
            lastName: 'Perez',
            email: 'juan@empresa.com',
            phoneNumber: '0991234567',
            role: 'Técnico de ATMs',
            username: 'juan.portal',
            rawPassword: 'Secret123!',
        ));

        self::assertNotNull($savedContact);
        self::assertSame(self::CONTACT_ID, (string) $savedContact->id());
        self::assertSame('Juan', $savedContact->firstName());
        self::assertSame('Perez', $savedContact->lastName());
        self::assertSame('juan@empresa.com', (string) $savedContact->email());
        self::assertSame('0991234567', (string) $savedContact->phoneNumber());
        self::assertSame(self::USER_ID, (string) $savedContact->userId());
        self::assertTrue($savedContact->isActive());
    }

    public function testThrowsWhenClientNotFound(): void
    {
        $clientRepo = $this->createMock(ClientRepositoryInterface::class);
        $clientRepo->method('findById')->willReturn(null);

        $contactRepo = $this->createMock(ContactRepositoryInterface::class);
        $contactRepo->expects($this->never())->method('save');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new AddContactHandler(
            $clientRepo,
            $contactRepo,
            $this->makeRoleRepository(),
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
        );

        $this->expectException(ClientNotFoundException::class);
        $this->expectExceptionMessage(self::CLIENT_ID);

        ($handler)(new AddContactCommand(
            clientId: self::CLIENT_ID,
            firstName: 'Juan',
            lastName: 'Perez',
            email: 'juan@empresa.com',
            phoneNumber: '0991234567',
            role: 'Técnico',
            username: 'juan.portal',
            rawPassword: 'Secret123!',
        ));
    }

    public function testAddsContactToInactiveClientSuccessfully(): void
    {
        $client = $this->makeInactiveClient();

        $clientRepo = $this->createMock(ClientRepositoryInterface::class);
        $clientRepo->method('findById')->willReturn($client);

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::CONTACT_ID);

        $savedContact = null;
        $contactRepo = $this->createMock(ContactRepositoryInterface::class);
        $contactRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Contact $c) use (&$savedContact): void {
                $savedContact = $c;
            });

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $handler = new AddContactHandler(
            $clientRepo,
            $contactRepo,
            $this->makeRoleRepository(),
            $this->makeRegisterUserHandler(),
            $transactionManager,
            $idGenerator,
        );

        ($handler)(new AddContactCommand(
            clientId: self::CLIENT_ID,
            firstName: 'Juan',
            lastName: 'Perez',
            email: 'juan@empresa.com',
            phoneNumber: '0991234567',
            role: 'Técnico',
            username: 'juan.portal',
            rawPassword: 'Secret123!',
        ));

        self::assertNotNull($savedContact);
    }
}
