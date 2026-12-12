<?php

declare(strict_types=1);

namespace App\Inventory\Application\Service;

use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Entities\SerializedStock;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

/**
 * Lazily links an existing SerializedStock with its traceability PartInstance.
 * It never creates or moves stock.
 */
final readonly class PartInstanceProvisioner
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private ProductRepositoryInterface $productRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function provisionFromSerializedStock(SerializedStock $stock): PartInstance
    {
        $existing = $this->partInstanceRepository->findBySourceSerializedStock($stock->id());
        if ($existing !== null) {
            return $existing;
        }

        $revision = $this->ensureLegacyRevision($stock->productId());

        $hasInterventions = $stock->repairCount() > 0;

        $part = PartInstance::register(
            id: new PartInstanceIdValueObject($this->idGenerator->generate()),
            productId: $stock->productId(),
            serial: (string) $stock->serialNumber(),
            currentRevisionId: $revision->id(),
            conditionInternal: $hasInterventions ? PartCondition::REPAIRED : PartCondition::NEW,
            conditionCommercial: $hasInterventions ? CommercialCondition::USED : CommercialCondition::NEW,
            sourceSerializedStockId: $stock->id(),
            currentLocationId: $stock->locationId(),
            reconditionCount: $stock->repairCount(),
        );

        $this->partInstanceRepository->save($part);

        return $part;
    }

    public function ensureLegacyRevision(ProductIdValueObject $productId): PartNumberRevision
    {
        $active = $this->revisionRepository->findActiveByProduct($productId);
        if ($active !== null) {
            return $active;
        }

        foreach ($this->revisionRepository->findByProduct($productId) as $revision) {
            if ($revision->source() === PartNumberSource::LEGACY) {
                return $revision;
            }
        }

        return $this->createLegacyRevision((string) $productId);
    }

    private function createLegacyRevision(string $productId): PartNumberRevision
    {
        $product = $this->productRepository->findById(new ProductIdValueObject($productId))
            ?? throw ProductNotFoundException::withId($productId);

        $revision = PartNumberRevision::register(
            id: new PartNumberRevisionIdValueObject($this->idGenerator->generate()),
            productId: $product->id(),
            partNumber: (string) $product->productCode(),
            revision: 'legacy',
            source: PartNumberSource::LEGACY,
            sourceVersion: null,
            effectiveFrom: new DateTimeImmutable('today'),
        );

        $this->revisionRepository->save($revision);

        return $revision;
    }
}
