<?php

declare(strict_types=1);

namespace App\Client\Application\Command\AddContact;

use App\Client\Application\Exception\ClientNotFoundException;
use App\Client\Domain\Entities\Contact;
use App\Client\Domain\Repositories\ClientRepositoryInterface;
use App\Client\Domain\Repositories\ContactRepositoryInterface;
use App\Client\Domain\ValueObjects\ClientIdValueObject;
use App\Client\Domain\ValueObjects\ContactEmailValueObject;
use App\Client\Domain\ValueObjects\ContactIdValueObject;
use App\Client\Domain\ValueObjects\ContactRoleValueObject;
use App\Identity\Application\Command\RegisterUser\RegisterUserCommand;
use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Application\Exception\RoleNotFoundException;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Shared\Domain\ValueObjects\PhoneNumberValueObject;

final readonly class AddContactHandler
{
    private const CLIENT_PORTAL_ROLE_SLUG = 'client_portal';

    public function __construct(
        private ClientRepositoryInterface $clientRepository,
        private ContactRepositoryInterface $contactRepository,
        private RoleRepositoryInterface $roleRepository,
        private RegisterUserHandler $registerUser,
        private TransactionManagerInterface $transactionManager,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(AddContactCommand $command): string
    {
        $clientId = new ClientIdValueObject($command->clientId);

        if ($this->clientRepository->findById($clientId) === null) {
            throw ClientNotFoundException::withId($command->clientId);
        }

        $role = $this->roleRepository->findBySlug(new RoleSlugValueObject(self::CLIENT_PORTAL_ROLE_SLUG))
            ?? throw RoleNotFoundException::withSlug(self::CLIENT_PORTAL_ROLE_SLUG);

        $this->transactionManager->begin();

        try {
            $userId = ($this->registerUser)(new RegisterUserCommand(
                username:    $command->username,
                rawPassword: $command->rawPassword,
                roleId:      (string) $role->id(),
            ));

            $contactId = $this->idGenerator->generate();

            $contact = Contact::create(
                id:          new ContactIdValueObject($contactId),
                clientId:    $clientId,
                firstName:   $command->firstName,
                lastName:    $command->lastName,
                email:       new ContactEmailValueObject($command->email),
                phoneNumber: new PhoneNumberValueObject($command->phoneNumber),
                role:        new ContactRoleValueObject($command->role),
                userId:      new UserIdValueObject($userId),
            );

            $this->contactRepository->save($contact);
            $this->transactionManager->commit();

            return $contactId;
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
