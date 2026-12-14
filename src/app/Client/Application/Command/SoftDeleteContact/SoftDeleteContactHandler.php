<?php

declare(strict_types=1);

namespace App\Client\Application\Command\SoftDeleteContact;

use App\Client\Application\Exception\ContactNotFoundException;
use App\Client\Domain\Repositories\ContactRepositoryInterface;
use App\Client\Domain\ValueObjects\ContactIdValueObject;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Application\Service\TransactionManagerInterface;

final readonly class SoftDeleteContactHandler
{
    public function __construct(
        private ContactRepositoryInterface $contactRepository,
        private UserRepositoryInterface $userRepository,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(SoftDeleteContactCommand $command): void
    {
        $this->transactionManager->begin();
        try {
            $contactId = new ContactIdValueObject($command->contactId);
            $contact = $this->contactRepository->findById($contactId)
                ?? throw ContactNotFoundException::withId($command->contactId);

            $contact->softDelete();

            $this->contactRepository->save($contact);

            $userId = $contact->userId();
            if ($userId !== null) {
                $user = $this->userRepository->findById($userId);
                if ($user !== null && !$user->isDeleted()) {
                    $user->softDelete();
                    $this->userRepository->save($user);
                }
            }

            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
