<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Enums\PartNumberStatus;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartNumberRevisionRepository implements PartNumberRevisionRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(PartNumberRevisionIdValueObject $id): ?PartNumberRevision
    {
        return $this->em->find(PartNumberRevision::class, $id);
    }

    public function findActiveByProduct(ProductIdValueObject $productId): ?PartNumberRevision
    {
        return $this->em->createQueryBuilder()
            ->select('r')->from(PartNumberRevision::class, 'r')
            ->where('r.productId = :productId')
            ->andWhere('r.status = :status')
            ->setParameter('productId', $productId, 'product_id')
            ->setParameter('status', PartNumberStatus::ACTIVE->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByProduct(ProductIdValueObject $productId, bool $includeSuperseded = true): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('r')->from(PartNumberRevision::class, 'r')
            ->where('r.productId = :productId')
            ->setParameter('productId', $productId, 'product_id')
            ->orderBy('r.effectiveFrom', 'DESC')
            ->addOrderBy('r.createdAt', 'DESC');

        if (!$includeSuperseded) {
            $qb->andWhere('r.status = :status')
                ->setParameter('status', PartNumberStatus::ACTIVE->value);
        }

        return $qb->getQuery()->getResult();
    }

    public function existsByProductPartNumberRevision(
        ProductIdValueObject $productId,
        string $partNumber,
        string $revision,
    ): bool {
        $count = $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')->from(PartNumberRevision::class, 'r')
            ->where('r.productId = :productId')
            ->andWhere('r.partNumber = :partNumber')
            ->andWhere('r.revision = :revision')
            ->setParameter('productId', $productId, 'product_id')
            ->setParameter('partNumber', $partNumber)
            ->setParameter('revision', $revision)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $count > 0;
    }

    public function save(PartNumberRevision $revision): void
    {
        $this->em->persist($revision);
        $this->em->flush();
    }
}
