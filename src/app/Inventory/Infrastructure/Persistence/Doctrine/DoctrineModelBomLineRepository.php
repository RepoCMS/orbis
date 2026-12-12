<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineModelBomLineRepository implements ModelBomLineRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findById(ModelBomLineIdValueObject $id): ?ModelBomLine
    {
        return $this->em->find(ModelBomLine::class, $id);
    }

    public function findEffective(
        DateTimeImmutable $asOf,
        ?BomScopeType $scopeType = null,
        ?string $atmModelId = null,
        ?string $modelFamily = null,
        ?string $moduleType = null,
        ?string $moduleNodeId = null,
        ?string $positionCode = null,
    ): array {
        $qb = $this->em->createQueryBuilder()
            ->select('l')->from(ModelBomLine::class, 'l')
            ->where('l.active = true')
            ->andWhere('l.effectiveFrom <= :asOf')
            ->andWhere('(l.effectiveTo IS NULL OR l.effectiveTo >= :asOf)')
            ->setParameter('asOf', $asOf, Types::DATE_MUTABLE)
            ->orderBy('l.scopeType', 'DESC')
            ->addOrderBy('l.positionCode', 'ASC');

        if ($scopeType !== null) {
            $qb->andWhere('l.scopeType = :scopeType')
                ->setParameter('scopeType', $scopeType, 'inventory_bom_scope_type');
        }

        if ($atmModelId !== null) {
            $qb->andWhere('(l.atmModelId = :atmModelId OR l.atmModelId IS NULL)')
                ->setParameter('atmModelId', $atmModelId);
        }

        if ($modelFamily !== null) {
            $qb->andWhere('(l.modelFamily = :modelFamily OR l.modelFamily IS NULL)')
                ->setParameter('modelFamily', $modelFamily);
        }

        if ($moduleType !== null) {
            $qb->andWhere('(l.moduleType = :moduleType OR l.moduleType IS NULL)')
                ->setParameter('moduleType', $moduleType);
        }

        if ($moduleNodeId !== null) {
            $qb->andWhere('(l.moduleNodeId = :moduleNodeId OR l.moduleNodeId IS NULL)')
                ->setParameter('moduleNodeId', $moduleNodeId);
        }

        if ($positionCode !== null) {
            $qb->andWhere('(l.positionCode = :positionCode OR l.positionCode IS NULL)')
                ->setParameter('positionCode', $positionCode);
        }

        return $qb->getQuery()->getResult();
    }

    public function save(ModelBomLine $line): void
    {
        $this->em->persist($line);
        $this->em->flush();
    }
}
