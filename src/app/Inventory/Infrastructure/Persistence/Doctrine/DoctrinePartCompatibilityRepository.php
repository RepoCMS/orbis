<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartCompatibility;
use App\Inventory\Domain\Repositories\PartCompatibilityRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartCompatibilityRepository implements PartCompatibilityRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(PartCompatibilityIdValueObject $id): ?PartCompatibility
    {
        return $this->em->find(PartCompatibility::class, $id);
    }

    public function findActiveByProduct(ProductIdValueObject $productId): array
    {
        return $this->em->createQueryBuilder()
            ->select('c')->from(PartCompatibility::class, 'c')
            ->where('c.partProductId = :productId')
            ->andWhere('c.active = true')
            ->setParameter('productId', $productId, 'product_id')
            ->orderBy('c.relation', 'ASC')
            ->getQuery()->getResult();
    }

    public function save(PartCompatibility $compatibility): void
    {
        $this->em->persist($compatibility);
        $this->em->flush();
    }
}
