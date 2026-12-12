<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\CostLayer;
use App\Inventory\Domain\Enums\CostLayerStatus;
use App\Inventory\Domain\Repositories\CostLayerRepositoryInterface;
use App\Inventory\Domain\ValueObjects\CostLayerIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineCostLayerRepository implements CostLayerRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(CostLayerIdValueObject $id): ?CostLayer
    {
        return $this->em->find(CostLayer::class, $id);
    }

    public function findByEntry(EntryIdValueObject $entryId): array
    {
        return $this->em->createQueryBuilder()
            ->select('c')
            ->from(CostLayer::class, 'c')
            ->where('c.entryId = :entryId')
            ->setParameter('entryId', $entryId, 'entry_id')
            ->orderBy('c.receivedAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOpenByProductForFifo(ProductIdValueObject $productId): array
    {
        return $this->em->createQueryBuilder()
            ->select('c')
            ->from(CostLayer::class, 'c')
            ->where('c.productId = :productId')
            ->andWhere('c.status = :status')
            ->andWhere('c.remainingQuantity > 0')
            ->setParameter('productId', $productId, 'product_id')
            ->setParameter('status', CostLayerStatus::OPEN, 'inventory_cost_layer_status')
            ->orderBy('c.receivedAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(CostLayer $costLayer): void
    {
        $this->em->persist($costLayer);
        $this->em->flush();
    }
}
