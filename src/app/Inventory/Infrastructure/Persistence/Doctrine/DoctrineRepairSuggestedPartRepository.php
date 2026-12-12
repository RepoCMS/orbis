<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\RepairSuggestedPart;
use App\Inventory\Domain\Repositories\RepairSuggestedPartRepositoryInterface;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineRepairSuggestedPartRepository implements RepairSuggestedPartRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByTemplate(RepairTemplateIdValueObject $templateId): array
    {
        return $this->em->createQueryBuilder()
            ->select('s')->from(RepairSuggestedPart::class, 's')
            ->where('s.repairTemplateId = :templateId')
            ->setParameter('templateId', $templateId, 'repair_template_id')
            ->orderBy('s.order', 'ASC')
            ->getQuery()->getResult();
    }

    public function deleteByTemplate(RepairTemplateIdValueObject $templateId): void
    {
        $this->em->createQueryBuilder()
            ->delete(RepairSuggestedPart::class, 's')
            ->where('s.repairTemplateId = :templateId')
            ->setParameter('templateId', $templateId, 'repair_template_id')
            ->getQuery()->execute();
    }

    public function save(RepairSuggestedPart $suggestedPart): void
    {
        $this->em->persist($suggestedPart);
        $this->em->flush();
    }
}
