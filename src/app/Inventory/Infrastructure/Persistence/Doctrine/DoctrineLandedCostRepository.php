<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\LandedCost;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\LandedCostIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineLandedCostRepository implements LandedCostRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(LandedCostIdValueObject $id): ?LandedCost
    {
        return $this->em->find(LandedCost::class, $id);
    }

    public function findByEntry(EntryIdValueObject $entryId): array
    {
        return $this->em->createQueryBuilder()
            ->select('l')
            ->from(LandedCost::class, 'l')
            ->where('l.entryId = :entryId')
            ->setParameter('entryId', $entryId, 'entry_id')
            ->orderBy('l.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function save(LandedCost $landedCost): void
    {
        $this->em->persist($landedCost);
        $this->em->flush();
    }
}
