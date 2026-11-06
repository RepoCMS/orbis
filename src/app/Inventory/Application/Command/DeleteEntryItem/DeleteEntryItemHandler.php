<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\DeleteEntryItem;

use App\Inventory\Application\Exception\EntryItemNotFoundException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Repositories\EntryItemRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;

final readonly class DeleteEntryItemHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private EntryItemRepositoryInterface $entryItemRepository,
    ) {
    }

    public function __invoke(DeleteEntryItemCommand $command): void
    {
        $entryId = new EntryIdValueObject($command->entryId);
        $entry   = $this->entryRepository->findById($entryId)
            ?? throw EntryNotFoundException::withId($command->entryId);

        $itemId = new EntryItemIdValueObject($command->entryItemId);
        $item   = $this->entryItemRepository->findById($itemId)
            ?? throw EntryItemNotFoundException::withId($command->entryItemId);

        if (!$item->entryId()->equals($entryId)) {
            throw EntryItemNotFoundException::withId($command->entryItemId);
        }

        if (!$entry->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" no está en borrador y no admite cambios.', $entry->reference())
            );
        }

        $this->entryItemRepository->delete($item);
    }
}
