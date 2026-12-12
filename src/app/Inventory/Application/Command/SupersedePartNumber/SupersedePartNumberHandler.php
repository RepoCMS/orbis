<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SupersedePartNumber;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Events\PartNumberSuperseded;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class SupersedePartNumberHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
        private DomainEventPublisherInterface $eventPublisher,
    ) {
    }

    public function __invoke(SupersedePartNumberCommand $command): PartNumberRevisionIdValueObject
    {
        $productId = new ProductIdValueObject($command->productId);
        if ($this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->productId);
        }

        $current = $this->revisionRepository->findActiveByProduct($productId)
            ?? throw PartNumberRevisionNotFoundException::forProduct($command->productId);

        if ($this->revisionRepository->existsByProductPartNumberRevision(
            $productId,
            trim($command->newPartNumber),
            trim($command->newRevision),
        )) {
            throw new InvalidPartInputException(sprintf(
                'La revisión "%s" del número de parte "%s" ya existe.',
                $command->newRevision,
                $command->newPartNumber,
            ));
        }

        $source = $this->source($command->source);
        $current->assertCanBeSupersededBy($source);

        $effectiveFrom = $this->date($command->effectiveFrom);
        $newId = new PartNumberRevisionIdValueObject($this->idGenerator->generate());

        $this->transactionManager->begin();

        try {
            $current->supersede($effectiveFrom);
            $this->revisionRepository->save($current);

            $revision = PartNumberRevision::register(
                id: $newId,
                productId: $productId,
                partNumber: $command->newPartNumber,
                revision: $command->newRevision,
                source: $source,
                sourceVersion: $command->sourceVersion,
                effectiveFrom: $effectiveFrom,
                supersedesId: $current->id(),
                notes: $command->reason,
            );

            $this->revisionRepository->save($revision);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        $this->eventPublisher->publish(new PartNumberSuperseded(
            productId: $command->productId,
            partNumberRevisionId: (string) $newId,
            previousRevisionId: (string) $current->id(),
            partNumber: trim($command->newPartNumber),
            revision: trim($command->newRevision),
            source: $source->value,
        ));

        return $newId;
    }

    private function source(string $value): PartNumberSource
    {
        try {
            return PartNumberSource::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('source', $value);
        }
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('effectiveFrom', $value);
        }
    }
}
