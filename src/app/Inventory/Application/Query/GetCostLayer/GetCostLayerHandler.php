<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetCostLayer;

use App\Inventory\Application\Exception\CostLayerNotFoundException;
use App\Inventory\Application\Query\Response\CostLayerResponse;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;

final readonly class GetCostLayerHandler
{
    public function __construct(
        private CostLayerRepositoryInterface $costLayerRepository,
    ) {
    }

    public function __invoke(GetCostLayerQuery $query): CostLayerResponse
    {
        $costLayer = $this->costLayerRepository->findById(new CostLayerIdValueObject($query->id))
            ?? throw CostLayerNotFoundException::withId($query->id);

        return CostLayerResponse::fromEntity($costLayer);
    }
}
