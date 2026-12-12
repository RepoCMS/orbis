<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartNumberHistory;

use App\Inventory\Application\Query\Response\PartNumberHistoryResponse;
use App\Inventory\Application\Query\Response\PartNumberRevisionResponse;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

final readonly class GetPartNumberHistoryHandler
{
    public function __construct(
        private PartNumberRevisionRepositoryInterface $revisionRepository,
    ) {
    }

    public function __invoke(GetPartNumberHistoryQuery $query): PartNumberHistoryResponse
    {
        $revisions = $this->revisionRepository->findByProduct(new ProductIdValueObject($query->productId));

        return new PartNumberHistoryResponse(
            productId: $query->productId,
            revisions: array_map(
                fn ($revision) => PartNumberRevisionResponse::fromEntity($revision),
                $revisions,
            ),
        );
    }
}
