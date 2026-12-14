<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineStandbyPeriodRepository implements StandbyPeriodRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function save(StandbyPeriod $period): void
    {
        $this->em->persist($period);
        $this->em->flush();
    }

    public function findById(StandbyPeriodIdValueObject $id): ?StandbyPeriod
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return StandbyPeriod[]
     */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->setParameter('employeeId', $employeeId)
            ->orderBy('p.startDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?StandbyPeriod {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->andWhere('p.status IN (:activeStatuses)')
            ->andWhere('p.startDate <= :endDate')
            ->andWhere('p.endDate >= :startDate')
            ->setParameter('employeeId', $employeeId)
            ->setParameter('activeStatuses', [
                StandbyPeriodStatus::SCHEDULED->value,
                StandbyPeriodStatus::IN_PROGRESS->value,
            ])
            ->setParameter('startDate', $startDate, 'date_immutable')
            ->setParameter('endDate', $endDate, 'date_immutable')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findActiveByEmployeeId(EmployeeIdValueObject $employeeId, DateTimeImmutable $on): ?StandbyPeriod
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->andWhere('p.status IN (:activeStatuses)')
            ->andWhere('p.startDate <= :on')
            ->andWhere('p.endDate >= :on')
            ->setParameter('employeeId', $employeeId)
            ->setParameter('activeStatuses', [
                StandbyPeriodStatus::SCHEDULED->value,
                StandbyPeriodStatus::IN_PROGRESS->value,
            ])
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return StandbyPeriod[]
     */
    public function findDueToStart(DateTimeImmutable $on): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.status = :status')
            ->andWhere('p.startDate <= :on')
            ->setParameter('status', StandbyPeriodStatus::SCHEDULED->value)
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return StandbyPeriod[]
     */
    public function findDueToEnd(DateTimeImmutable $on): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(StandbyPeriod::class, 'p')
            ->where('p.status = :status')
            ->andWhere('p.endDate <= :on')
            ->setParameter('status', StandbyPeriodStatus::IN_PROGRESS->value)
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getResult();
    }

    public function delete(StandbyPeriodIdValueObject $id): void
    {
        $period = $this->findById($id);

        if ($period === null) {
            return;
        }

        $this->em->remove($period);
        $this->em->flush();
    }
}
