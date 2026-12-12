<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartCompatibilityRelation;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartCompatibilityRelationEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_compatibility_relation';
    }

    protected function getEnumClass(): string
    {
        return PartCompatibilityRelation::class;
    }
}
