<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\ValueObjects\CostLayerAdjustmentIdValueObject;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use DateTimeImmutable;

final class CostLayerAdjustment
{
    private function __construct(
        private CostLayerAdjustmentIdValueObject $id,
        private CostLayerIdValueObject $costLayerId,
        private LandedCostIdValueObject $landedCostId,
        private int $quantity,
        private string $previousLandedUnitCost,
        private string $newLandedUnitCost,
        private string $amount,
        private string $reason,
        private DateTimeImmutable $createdAt,
        private UserIdValueObject $createdBy,
    ) {
    }

    public static function create(
        CostLayerAdjustmentIdValueObject $id,
        CostLayerIdValueObject $costLayerId,
        LandedCostIdValueObject $landedCostId,
        int $quantity,
        string $previousLandedUnitCost,
        string $newLandedUnitCost,
        string $amount,
        string $reason,
        UserIdValueObject $createdBy,
    ): self {
        return new self(
            id: $id,
            costLayerId: $costLayerId,
            landedCostId: $landedCostId,
            quantity: $quantity,
            previousLandedUnitCost: $previousLandedUnitCost,
            newLandedUnitCost: $newLandedUnitCost,
            amount: $amount,
            reason: trim($reason),
            createdAt: new DateTimeImmutable(),
            createdBy: $createdBy,
        );
    }

    public function id(): CostLayerAdjustmentIdValueObject
    {
        return $this->id;
    }

    public function costLayerId(): CostLayerIdValueObject
    {
        return $this->costLayerId;
    }

    public function landedCostId(): LandedCostIdValueObject
    {
        return $this->landedCostId;
    }

    public function quantity(): int
    {
        return $this->quantity;
    }

    public function previousLandedUnitCost(): string
    {
        return $this->previousLandedUnitCost;
    }

    public function newLandedUnitCost(): string
    {
        return $this->newLandedUnitCost;
    }

    public function amount(): string
    {
        return $this->amount;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function createdBy(): UserIdValueObject
    {
        return $this->createdBy;
    }
}
