<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartInstallationRepository implements PartInstallationRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(PartInstallationIdValueObject $id): ?PartInstallation
    {
        return $this->em->find(PartInstallation::class, $id);
    }

    public function findActiveByPartInstance(PartInstanceIdValueObject $partInstanceId): ?PartInstallation
    {
        return $this->em->createQueryBuilder()
            ->select('i')->from(PartInstallation::class, 'i')
            ->where('i.partInstanceId = :partInstanceId')
            ->andWhere('i.removedAt IS NULL')
            ->setParameter('partInstanceId', $partInstanceId, 'part_instance_id')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActiveByPosition(
        string $terminalAssignmentId,
        string $modulePath,
        ?string $positionCode,
    ): ?PartInstallation {
        $qb = $this->em->createQueryBuilder()
            ->select('i')->from(PartInstallation::class, 'i')
            ->where('i.terminalAssignmentId = :terminalAssignmentId')
            ->andWhere('i.modulePath = :modulePath')
            ->andWhere('i.removedAt IS NULL')
            ->setParameter('terminalAssignmentId', $terminalAssignmentId)
            ->setParameter('modulePath', $modulePath)
            ->setMaxResults(1);

        if ($positionCode === null) {
            $qb->andWhere('i.positionCode IS NULL');
        } else {
            $qb->andWhere('i.positionCode = :positionCode')
                ->setParameter('positionCode', $positionCode);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array
    {
        return $this->em->createQueryBuilder()
            ->select('i')->from(PartInstallation::class, 'i')
            ->where('i.partInstanceId = :partInstanceId')
            ->setParameter('partInstanceId', $partInstanceId, 'part_instance_id')
            ->orderBy('i.installedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByTerminalAssignment(
        string $terminalAssignmentId,
        ?string $modulePath = null,
        ?string $positionCode = null,
        bool $includeHistory = true,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('i')->from(PartInstallation::class, 'i')
            ->where('i.terminalAssignmentId = :terminalAssignmentId')
            ->setParameter('terminalAssignmentId', $terminalAssignmentId)
            ->orderBy('i.installedAt', 'DESC');

        if ($modulePath !== null) {
            $qb->andWhere('i.modulePath = :modulePath')
                ->setParameter('modulePath', $modulePath);
        }

        if ($positionCode !== null) {
            $qb->andWhere('i.positionCode = :positionCode')
                ->setParameter('positionCode', $positionCode);
        }

        if (!$includeHistory) {
            $qb->andWhere('i.removedAt IS NULL');
        }

        return $qb->getQuery()->getResult();
    }

    public function save(PartInstallation $installation): void
    {
        $this->em->persist($installation);
        $this->em->flush();
    }
}
