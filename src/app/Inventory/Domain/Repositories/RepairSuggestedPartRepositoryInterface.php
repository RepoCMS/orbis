<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\RepairSuggestedPart;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;

interface RepairSuggestedPartRepositoryInterface
{
    /** @return RepairSuggestedPart[] */
    public function findByTemplate(RepairTemplateIdValueObject $templateId): array;

    public function deleteByTemplate(RepairTemplateIdValueObject $templateId): void;

    public function save(RepairSuggestedPart $suggestedPart): void;
}
