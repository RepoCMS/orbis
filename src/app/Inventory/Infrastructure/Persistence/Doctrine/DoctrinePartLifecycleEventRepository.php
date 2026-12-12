<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrinePartLifecycleEventRepository implements PartLifecycleEventRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array
    {
        return $this->em->createQueryBuilder()
            ->select('e')->from(PartLifecycleEvent::class, 'e')
            ->where('e.partInstanceId = :partInstanceId')
            ->setParameter('partInstanceId', $partInstanceId, 'part_instance_id')
            ->orderBy('e.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByTerminalAssignment(
        string $terminalAssignmentId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $partInstanceId = null,
        ?string $modulePath = null,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('e')->from(PartLifecycleEvent::class, 'e')
            ->where('e.terminalAssignmentId = :terminalAssignmentId')
            ->setParameter('terminalAssignmentId', $terminalAssignmentId)
            ->orderBy('e.occurredAt', 'ASC');

        if ($from !== null) {
            $qb->andWhere('e.occurredAt >= :from')->setParameter('from', $from, Types::DATETIME_IMMUTABLE);
        }

        if ($to !== null) {
            $qb->andWhere('e.occurredAt <= :to')->setParameter('to', $to, Types::DATETIME_IMMUTABLE);
        }

        if ($partInstanceId !== null) {
            $qb->andWhere('e.partInstanceId = :partInstanceId')
                ->setParameter('partInstanceId', new PartInstanceIdValueObject($partInstanceId), 'part_instance_id');
        }

        if ($modulePath !== null) {
            $qb->andWhere('e.modulePath = :modulePath')->setParameter('modulePath', $modulePath);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(PartLifecycleEvent $event): void
    {
        $this->em->persist($event);
        $this->em->flush();
    }
}
