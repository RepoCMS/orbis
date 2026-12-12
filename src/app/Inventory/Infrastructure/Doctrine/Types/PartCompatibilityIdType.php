<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartCompatibilityIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartCompatibilityIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_compatibility_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartCompatibilityIdValueObject::class;
    }
}
