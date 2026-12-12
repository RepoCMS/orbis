<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\CostLayerAdjustment;
use App\Inventory\Domain\Repositories\CostLayerAdjustmentRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineCostLayerAdjustmentRepository implements CostLayerAdjustmentRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByLandedCost(LandedCostIdValueObject $landedCostId): array
    {
        return $this->em->createQueryBuilder()
            ->select('a')
            ->from(CostLayerAdjustment::class, 'a')
            ->where('a.landedCostId = :landedCostId')
            ->setParameter('landedCostId', $landedCostId, 'landed_cost_id')
            ->orderBy('a.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(CostLayerAdjustment $adjustment): void
    {
        $this->em->persist($adjustment);
        $this->em->flush();
    }
}
