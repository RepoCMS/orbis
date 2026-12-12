<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterEntryProcurement;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Domain\Entities\EntryProcurement;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\EntryProcurementRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;

final readonly class RegisterEntryProcurementHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private EntryProcurementRepositoryInterface $entryProcurementRepository,
    ) {
    }

    public function __invoke(RegisterEntryProcurementCommand $command): EntryProcurement
    {
        $entryId = new EntryIdValueObject($command->entryId);
        $entry = $this->entryRepository->findById($entryId)
            ?? throw EntryNotFoundException::withId($command->entryId);

        if (!$entry->isDraft()) {
            throw new EntryAlreadyConfirmedException(
                sprintf('La entrada "%s" ya fue confirmada y no admite datos de compra.', $entry->reference()),
            );
        }

        if ($entry->sourceType() !== EntrySourceType::PURCHASE_ORDER) {
            throw InvalidEntrySourceException::procurementNotAllowed();
        }

        $receivedBy = $entry->createdBy();
        if ($command->receivedBy !== null && trim($command->receivedBy) !== '') {
            $receivedBy = new UserIdValueObject(trim($command->receivedBy));
        }

        $existing = $this->entryProcurementRepository->findByEntryId($entryId);

        if ($existing === null) {
            $procurement = EntryProcurement::create(
                entryId: $entryId,
                supplierInvoice: $command->supplierInvoice,
                packingList: $command->packingList,
                currency: $command->currency,
                exchangeRate: $command->exchangeRate,
                receivedAt: $command->receivedAt,
                receivedBy: $receivedBy,
                evidenceIds: $command->evidenceIds,
                notes: $command->notes,
            );
        } else {
            $existing->update(
                supplierInvoice: $command->supplierInvoice,
                packingList: $command->packingList,
                currency: $command->currency,
                exchangeRate: $command->exchangeRate,
                receivedAt: $command->receivedAt,
                receivedBy: $receivedBy,
                evidenceIds: $command->evidenceIds,
                notes: $command->notes,
            );
            $procurement = $existing;
        }

        $this->entryProcurementRepository->save($procurement);

        return $procurement;
    }
}
