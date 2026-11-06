<?php

declare(strict_types=1);

namespace App\Support\Infrastructure\Persistence\Doctrine;

use App\Support\Domain\Criteria\TicketSearchCriteria;
use App\Support\Domain\Entities\Ticket;
use App\Support\Domain\Entities\TicketAssignment;
use App\Support\Domain\Enums\TicketStatus;
use App\Support\Domain\Repositories\TicketRepositoryInterface;
use App\Support\Domain\ValueObjects\TicketIdValueObject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

final class DoctrineTicketRepository implements TicketRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function findById(TicketIdValueObject $id): ?Ticket
    {
        return $this->entityManager->getRepository(Ticket::class)->find((string) $id);
    }

    public function findByTicketNumber(string $ticketNumber): ?Ticket
    {
        return $this->entityManager->getRepository(Ticket::class)
            ->findOneBy(['ticketNumber' => $ticketNumber]);
    }

    /** @param TicketStatus[] $statuses */
    public function findByStatuses(array $statuses): array
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('t')
            ->from(Ticket::class, 't')
            ->where('t.status IN (:statuses)')
            ->andWhere('t.deletedAt IS NULL')
            ->setParameter('statuses', array_map(fn (TicketStatus $s) => $s->value, $statuses))
            ->orderBy('t.scheduledAt', 'ASC');

        return $qb->getQuery()->getResult();
    }

    public function findByClientId(string $clientId): array
    {
        return $this->entityManager->getRepository(Ticket::class)
            ->findBy(['clientId' => $clientId, 'deletedAt' => null], ['scheduledAt' => 'DESC']);
    }

    public function findByEmployeeId(string $employeeId): array
    {
        // Tickets where the employee has an assignment
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('DISTINCT t')
            ->from(Ticket::class, 't')
            ->join(
                \App\Support\Domain\Entities\TicketAssignment::class,
                'a',
                'WITH',
                'a.ticketId = t.id AND a.employeeId = :employeeId',
            )
            ->where('t.deletedAt IS NULL')
            ->setParameter('employeeId', $employeeId)
            ->orderBy('t.scheduledAt', 'DESC');

        return $qb->getQuery()->getResult();
    }

    public function findAll(): array
    {
        return $this->entityManager->getRepository(Ticket::class)
            ->findBy(['deletedAt' => null], ['scheduledAt' => 'DESC']);
    }

    public function search(TicketSearchCriteria $criteria): array
    {
        $qb = $this->createSearchQueryBuilder($criteria)
            ->orderBy('t.createdAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->setFirstResult($criteria->offset())
            ->setMaxResults($criteria->limit);

        return $qb->getQuery()->getResult();
    }

    public function count(TicketSearchCriteria $criteria): int
    {
        $qb = $this->createSearchQueryBuilder($criteria)
            ->select('COUNT(t.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function createSearchQueryBuilder(TicketSearchCriteria $criteria): QueryBuilder
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Ticket::class, 't')
            ->where('t.deletedAt IS NULL');

        if ($criteria->clientId !== null) {
            $qb->andWhere('t.clientId = :clientId')
                ->setParameter('clientId', $criteria->clientId);
        }

        if ($criteria->employeeId !== null) {
            $qb->andWhere(sprintf(
                'EXISTS (SELECT a.id FROM %s a WHERE a.ticketId = t.id AND a.employeeId = :employeeId AND a.releasedAt IS NULL)',
                TicketAssignment::class,
            ))->setParameter('employeeId', $criteria->employeeId);
        }

        if ($criteria->statuses !== []) {
            $qb->andWhere('t.status IN (:statuses)')
                ->setParameter('statuses', array_map(
                    static fn ($status) => $status->value,
                    $criteria->statuses,
                ));
        }

        if ($criteria->dateFrom !== null) {
            $qb->andWhere('t.scheduledAt >= :dateFrom')
                ->setParameter('dateFrom', $criteria->dateFrom);
        }

        if ($criteria->dateTo !== null) {
            $qb->andWhere('t.scheduledAt <= :dateTo')
                ->setParameter('dateTo', $criteria->dateTo);
        }

        return $qb;
    }

    public function nextTicketSequence(int $year): int
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(t.id)')
            ->from(Ticket::class, 't')
            ->where('t.ticketNumber LIKE :prefix')
            ->setParameter('prefix', "TK-{$year}-%");

        return (int) $qb->getQuery()->getSingleScalarResult() + 1;
    }

    public function save(Ticket $ticket): void
    {
        $this->entityManager->persist($ticket);
        $this->entityManager->flush();
    }

    public function delete(TicketIdValueObject $id): void
    {
        $ticket = $this->findById($id);
        if ($ticket === null) {
            return;
        }
        $ticket->softDelete();
        $this->entityManager->flush();
    }
}
