<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSupplierRepository implements SupplierRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function findById(SupplierIdValueObject $id): ?Supplier
    {
        return $this->em->find(Supplier::class, $id);
    }

    public function findByCode(string $code): ?Supplier
    {
        return $this->em->createQueryBuilder()
            ->select('s')
            ->from(Supplier::class, 's')
            ->where('s.code = :code')
            ->setParameter('code', strtoupper(trim($code)))
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findAll(?bool $active = null): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('s')
            ->from(Supplier::class, 's')
            ->orderBy('s.name', 'ASC');

        if ($active !== null) {
            $qb->andWhere('s.active = :active')
                ->setParameter('active', $active);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(Supplier $supplier): void
    {
        $this->em->persist($supplier);
        $this->em->flush();
    }
}
