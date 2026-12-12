<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\RepairTemplate;
use App\Inventory\Domain\Repositories\RepairTemplateRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineRepairTemplateRepository implements RepairTemplateRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(RepairTemplateIdValueObject $id): ?RepairTemplate
    {
        return $this->em->find(RepairTemplate::class, $id);
    }

    public function findByCode(string $code): ?RepairTemplate
    {
        return $this->em->createQueryBuilder()
            ->select('t')->from(RepairTemplate::class, 't')
            ->where('t.code = :code')
            ->setParameter('code', trim($code))
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    public function findActiveMatching(
        ?ProductIdValueObject $productId = null,
        ?string $modelId = null,
        ?string $moduleType = null,
        ?string $diagnosisCode = null,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('t')->from(RepairTemplate::class, 't')
            ->where('t.active = true')
            ->orderBy('t.name', 'ASC');

        if ($productId !== null) {
            $qb->andWhere('(t.appliesToProductId = :productId OR t.appliesToProductId IS NULL)')
                ->setParameter('productId', $productId, 'product_id');
        }

        if ($modelId !== null) {
            $qb->andWhere('(t.appliesToModelId = :modelId OR t.appliesToModelId IS NULL)')
                ->setParameter('modelId', $modelId);
        }

        if ($moduleType !== null) {
            $qb->andWhere('(t.moduleType = :moduleType OR t.moduleType IS NULL)')
                ->setParameter('moduleType', $moduleType);
        }

        if ($diagnosisCode !== null) {
            $qb->andWhere('(t.diagnosisCode = :diagnosisCode OR t.diagnosisCode IS NULL)')
                ->setParameter('diagnosisCode', $diagnosisCode);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(RepairTemplate $template): void
    {
        $this->em->persist($template);
        $this->em->flush();
    }
}
