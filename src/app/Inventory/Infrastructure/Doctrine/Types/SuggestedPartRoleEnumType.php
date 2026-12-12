<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\SuggestedPartRole;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class SuggestedPartRoleEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_suggested_part_role';
    }

    protected function getEnumClass(): string
    {
        return SuggestedPartRole::class;
    }
}
