<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateEntry;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\EntryReferenceAlreadyExistsException;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Exceptions\InvalidEntryReferenceException;
use App\Inventory\Domain\Exceptions\InvalidEntrySourceException;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CreateEntryHandler
{
    private const REFERENCE_MAX_LENGTH = 100;

    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(CreateEntryCommand $command): EntryIdValueObject
    {
        $reference = trim($command->reference);

        if ($reference === '') {
            throw InvalidEntryReferenceException::empty();
        }

        if (mb_strlen($reference) > self::REFERENCE_MAX_LENGTH) {
            throw InvalidEntryReferenceException::tooLong(self::REFERENCE_MAX_LENGTH);
        }

        $sourceType      = $this->resolveSourceType($command->sourceType);
        $purchaseOrderId = $this->normalizePurchaseOrderId($command->purchaseOrderId);

        if ($sourceType->requiresPurchaseOrder()) {
            if ($purchaseOrderId === null) {
                throw InvalidEntrySourceException::purchaseOrderRequired();
            }

            $purchaseOrder = $this->purchaseOrderRepository->findById($purchaseOrderId)
                ?? throw PurchaseOrderNotFoundException::withId((string) $purchaseOrderId);

            if ($purchaseOrder->isCancelled()) {
                throw PurchaseOrderNotReceivableException::cancelled($purchaseOrder->reference());
            }

            if (!$purchaseOrder->canReceive()) {
                throw PurchaseOrderNotReceivableException::notOpen($purchaseOrder->reference());
            }
        } else {
            if ($purchaseOrderId !== null) {
                throw InvalidEntrySourceException::purchaseOrderNotAllowed();
            }
        }

        if ($this->entryRepository->findByReference($reference) !== null) {
            throw EntryReferenceAlreadyExistsException::withReference($reference);
        }

        $id = new EntryIdValueObject($this->idGenerator->generate());

        $entry = Entry::create(
            id:              $id,
            reference:       $reference,
            notes:           $command->notes,
            createdBy:       new UserIdValueObject($command->createdBy),
            sourceType:      $sourceType,
            purchaseOrderId: $purchaseOrderId,
            originReference: $command->originReference,
            totalCost:       $command->totalCost,
        );

        $this->entryRepository->save($entry);

        return $id;
    }

    private function resolveSourceType(string $sourceType): EntrySourceType
    {
        $normalized = trim($sourceType);

        if ($normalized === '') {
            throw InvalidEntrySourceException::required();
        }

        return EntrySourceType::tryFrom($normalized)
            ?? throw InvalidEntrySourceException::invalid($normalized);
    }

    private function normalizePurchaseOrderId(?string $purchaseOrderId): ?PurchaseOrderIdValueObject
    {
        if ($purchaseOrderId === null) {
            return null;
        }

        $normalized = trim($purchaseOrderId);

        if ($normalized === '') {
            return null;
        }

        return new PurchaseOrderIdValueObject($normalized);
    }
}
