<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class RepairTemplateIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'repair_template_id';
    }

    protected function getValueObjectClass(): string
    {
        return RepairTemplateIdValueObject::class;
    }
}
