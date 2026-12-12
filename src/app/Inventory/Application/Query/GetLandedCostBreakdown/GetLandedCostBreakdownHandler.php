<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetLandedCostBreakdown;

use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Query\Response\CostLayerResponse;
use App\Inventory\Application\Query\Response\LandedCostBreakdownResponse;
use App\Inventory\Application\Query\Response\LandedCostResponse;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;

final readonly class GetLandedCostBreakdownHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
        private LandedCostRepositoryInterface $landedCostRepository,
        private CostLayerRepositoryInterface $costLayerRepository,
    ) {
    }

    public function __invoke(GetLandedCostBreakdownQuery $query): LandedCostBreakdownResponse
    {
        $entryId = new EntryIdValueObject($query->entryId);

        if ($this->entryRepository->findById($entryId) === null) {
            throw EntryNotFoundException::withId($query->entryId);
        }

        return new LandedCostBreakdownResponse(
            entryId: $query->entryId,
            landedCosts: array_map(
                static fn ($landedCost): LandedCostResponse => LandedCostResponse::fromEntity($landedCost),
                $this->landedCostRepository->findByEntry($entryId),
            ),
            layers: array_map(
                static fn ($layer): CostLayerResponse => CostLayerResponse::fromEntity($layer),
                $this->costLayerRepository->findByEntry($entryId),
            ),
        );
    }
}
