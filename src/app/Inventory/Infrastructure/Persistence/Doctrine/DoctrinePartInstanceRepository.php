<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartInstanceRepository implements PartInstanceRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(PartInstanceIdValueObject $id): ?PartInstance
    {
        return $this->em->find(PartInstance::class, $id);
    }

    public function findBySerial(string $serial): ?PartInstance
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(PartInstance::class, 'p')
            ->where('p.serial = :serial')
            ->setParameter('serial', $serial)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findBySourceSerializedStock(SerializedStockIdValueObject $stockId): ?PartInstance
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(PartInstance::class, 'p')
            ->where('p.sourceSerializedStockId = :stockId')
            ->setParameter('stockId', $stockId, 'serialized_stock_id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByStatus(PartInstanceStatus $status): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(PartInstance::class, 'p')
            ->where('p.status = :status')
            ->setParameter('status', $status->value)
            ->orderBy('p.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findAll(?int $limit = null): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('p')->from(PartInstance::class, 'p')
            ->orderBy('p.createdAt', 'DESC');

        if ($limit !== null) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    public function findDueForReplacement(int $limit = 100): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(PartInstance::class, 'p')
            ->where('p.reconditionCount >= p.maxReconditionSnapshot OR p.failureCount >= 3')
            ->andWhere('p.status NOT IN (:terminalStatuses)')
            ->setParameter('terminalStatuses', [
                PartInstanceStatus::SCRAPPED->value,
                PartInstanceStatus::LOST->value,
                PartInstanceStatus::CONSUMED->value,
            ])
            ->orderBy('p.reconditionCount', 'DESC')
            ->addOrderBy('p.failureCount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function save(PartInstance $partInstance): void
    {
        $this->em->persist($partInstance);
        $this->em->flush();
    }
}
