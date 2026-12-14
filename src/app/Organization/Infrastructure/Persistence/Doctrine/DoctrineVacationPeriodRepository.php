<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineVacationPeriodRepository implements VacationPeriodRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function save(VacationPeriod $period): void
    {
        $this->em->persist($period);
        $this->em->flush();
    }

    public function findById(VacationPeriodIdValueObject $id): ?VacationPeriod
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return VacationPeriod[]
     */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->setParameter('employeeId', $employeeId)
            ->orderBy('p.startDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findActiveByEmployeeId(EmployeeIdValueObject $employeeId, DateTimeImmutable $on): ?VacationPeriod
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->andWhere('p.status IN (:activeStatuses)')
            ->andWhere('p.startDate <= :on')
            ->andWhere('p.endDate >= :on')
            ->setParameter('employeeId', $employeeId)
            ->setParameter('activeStatuses', [
                VacationPeriodStatus::SCHEDULED->value,
                VacationPeriodStatus::IN_PROGRESS->value,
            ])
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?VacationPeriod {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.employeeId = :employeeId')
            ->andWhere('p.status IN (:activeStatuses)')
            ->andWhere('p.startDate <= :endDate')
            ->andWhere('p.endDate >= :startDate')
            ->setParameter('employeeId', $employeeId)
            ->setParameter('activeStatuses', [
                VacationPeriodStatus::SCHEDULED->value,
                VacationPeriodStatus::IN_PROGRESS->value,
            ])
            ->setParameter('startDate', $startDate, 'date_immutable')
            ->setParameter('endDate', $endDate, 'date_immutable')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return VacationPeriod[]
     */
    public function findDueToStart(DateTimeImmutable $on): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.status = :status')
            ->andWhere('p.startDate <= :on')
            ->setParameter('status', VacationPeriodStatus::SCHEDULED->value)
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return VacationPeriod[]
     */
    public function findDueToEnd(DateTimeImmutable $on): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(VacationPeriod::class, 'p')
            ->where('p.status = :status')
            ->andWhere('p.endDate <= :on')
            ->setParameter('status', VacationPeriodStatus::IN_PROGRESS->value)
            ->setParameter('on', $on, 'date_immutable')
            ->getQuery()
            ->getResult();
    }

    public function delete(VacationPeriodIdValueObject $id): void
    {
        $period = $this->findById($id);

        if ($period === null) {
            return;
        }

        $this->em->remove($period);
        $this->em->flush();
    }
}
