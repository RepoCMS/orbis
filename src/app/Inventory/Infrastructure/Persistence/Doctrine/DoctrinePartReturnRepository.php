<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartReturn;
use App\Inventory\Domain\Repositories\PartReturnRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartReturnRepository implements PartReturnRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array
    {
        return $this->em->createQueryBuilder()
            ->select('r')->from(PartReturn::class, 'r')
            ->where('r.partInstanceId = :partInstanceId')
            ->setParameter('partInstanceId', $partInstanceId, 'part_instance_id')
            ->orderBy('r.receivedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function save(PartReturn $return): void
    {
        $this->em->persist($return);
        $this->em->flush();
    }
}
