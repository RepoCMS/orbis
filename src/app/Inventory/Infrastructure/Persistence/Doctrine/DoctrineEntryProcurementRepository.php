<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Persistence\Doctrine;

use App\Inventory\Domain\Entities\EntryProcurement;
use App\Inventory\Domain\Repositories\EntryProcurementRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineEntryProcurementRepository implements EntryProcurementRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function findByEntryId(EntryIdValueObject $entryId): ?EntryProcurement
    {
        return $this->em->find(EntryProcurement::class, $entryId);
    }

    public function save(EntryProcurement $procurement): void
    {
        $this->em->persist($procurement);
        $this->em->flush();
    }
}
