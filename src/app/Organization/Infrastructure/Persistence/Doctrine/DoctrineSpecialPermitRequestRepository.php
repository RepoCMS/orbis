<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Persistence\Doctrine;

use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSpecialPermitRequestRepository implements SpecialPermitRequestRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function save(SpecialPermitRequest $request): void
    {
        $this->em->persist($request);
        $this->em->flush();
    }

    public function findById(SpecialPermitRequestIdValueObject $id): ?SpecialPermitRequest
    {
        return $this->em->createQueryBuilder()
            ->select('r')
            ->from(SpecialPermitRequest::class, 'r')
            ->where('r.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return SpecialPermitRequest[]
     */
    public function findByEmployeeId(EmployeeIdValueObject $employeeId): array
    {
        return $this->em->createQueryBuilder()
            ->select('r')
            ->from(SpecialPermitRequest::class, 'r')
            ->where('r.employeeId = :employeeId')
            ->setParameter('employeeId', $employeeId)
            ->orderBy('r.startDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOverlapping(
        EmployeeIdValueObject $employeeId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate,
    ): ?SpecialPermitRequest {
        return $this->em->createQueryBuilder()
            ->select('r')
            ->from(SpecialPermitRequest::class, 'r')
            ->where('r.employeeId = :employeeId')
            ->andWhere('r.status IN (:activeStatuses)')
            ->andWhere('r.startDate <= :endDate')
            ->andWhere('r.endDate >= :startDate')
            ->setParameter('employeeId', $employeeId)
            ->setParameter('activeStatuses', [
                SpecialPermitRequestStatus::PENDING->value,
                SpecialPermitRequestStatus::APPROVED->value,
            ])
            ->setParameter('startDate', $startDate, 'date_immutable')
            ->setParameter('endDate', $endDate, 'date_immutable')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function delete(SpecialPermitRequestIdValueObject $id): void
    {
        $request = $this->findById($id);

        if ($request === null) {
            return;
        }

        $this->em->remove($request);
        $this->em->flush();
    }
}
