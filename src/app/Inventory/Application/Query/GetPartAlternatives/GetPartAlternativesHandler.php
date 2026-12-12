<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartAlternatives;

use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\PartAlternativeResponse;
use App\Inventory\Domain\Repositories\PartCompatibilityRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

final readonly class GetPartAlternativesHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartCompatibilityRepositoryInterface $compatibilityRepository,
        private ProductRepositoryInterface $productRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
    ) {
    }

    /** @return list<PartAlternativeResponse> */
    public function __invoke(GetPartAlternativesQuery $query): array
    {
        $part = $this->partInstanceRepository->findById(new PartInstanceIdValueObject($query->partInstanceId))
            ?? throw PartInstanceNotFoundException::withId($query->partInstanceId);

        $responses = [];

        foreach ($this->compatibilityRepository->findActiveByProduct($part->productId()) as $compatibility) {
            $product = $this->productRepository->findById($compatibility->compatibleProductId());
            $revision = $this->revisionRepository->findActiveByProduct($compatibility->compatibleProductId());

            $responses[] = new PartAlternativeResponse(
                compatibilityId: (string) $compatibility->id(),
                relation: $compatibility->relation()->value,
                productId: (string) $compatibility->compatibleProductId(),
                partNumber: $product !== null ? (string) $product->productCode() : null,
                description: $product?->description(),
                revision: $revision !== null ? $revision->revision() : null,
                notes: $compatibility->notes(),
            );
        }

        return $responses;
    }
}
