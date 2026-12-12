<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\RepairSuggestedPartIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class RepairSuggestedPartIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'repair_suggested_part_id';
    }

    protected function getValueObjectClass(): string
    {
        return RepairSuggestedPartIdValueObject::class;
    }
}
