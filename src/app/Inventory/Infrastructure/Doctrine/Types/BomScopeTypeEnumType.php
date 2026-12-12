<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\BomScopeType;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class BomScopeTypeEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_bom_scope_type';
    }

    protected function getEnumClass(): string
    {
        return BomScopeType::class;
    }
}
