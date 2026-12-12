<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\RepairPolicy;
use App\Inventory\Domain\Repositories\RepairPolicyRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineRepairPolicyRepository implements RepairPolicyRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(RepairPolicyIdValueObject $id): ?RepairPolicy
    {
        return $this->em->find(RepairPolicy::class, $id);
    }

    public function findActiveForProductOrCategory(
        ?ProductIdValueObject $productId,
        ?string $category,
    ): ?RepairPolicy {
        if ($productId !== null) {
            return $this->em->createQueryBuilder()
                ->select('p')->from(RepairPolicy::class, 'p')
                ->where('p.productId = :productId')
                ->andWhere('p.active = true')
                ->setParameter('productId', $productId, 'product_id')
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();
        }

        if ($category === null || trim($category) === '') {
            return null;
        }

        return $this->em->createQueryBuilder()
            ->select('p')->from(RepairPolicy::class, 'p')
            ->where('p.category = :category')
            ->andWhere('p.active = true')
            ->setParameter('category', trim($category))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActive(): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(RepairPolicy::class, 'p')
            ->where('p.active = true')
            ->orderBy('p.productId', 'ASC')
            ->addOrderBy('p.category', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(RepairPolicy $policy): void
    {
        $this->em->persist($policy);
        $this->em->flush();
    }
}
