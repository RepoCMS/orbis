<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\RepairTemplate;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;

interface RepairTemplateRepositoryInterface
{
    public function findById(RepairTemplateIdValueObject $id): ?RepairTemplate;

    public function findByCode(string $code): ?RepairTemplate;

    /** @return RepairTemplate[] */
    public function findActiveMatching(
        ?ProductIdValueObject $productId = null,
        ?string $modelId = null,
        ?string $moduleType = null,
        ?string $diagnosisCode = null,
    ): array;

    public function save(RepairTemplate $template): void;
}
