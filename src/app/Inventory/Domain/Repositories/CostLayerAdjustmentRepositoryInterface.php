<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\CostLayerAdjustment;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;

interface CostLayerAdjustmentRepositoryInterface
{
    /** @return CostLayerAdjustment[] */
    public function findByLandedCost(LandedCostIdValueObject $landedCostId): array;

    public function save(CostLayerAdjustment $adjustment): void;
}
