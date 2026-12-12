<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\BomSource;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class BomSourceEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_bom_source';
    }

    protected function getEnumClass(): string
    {
        return BomSource::class;
    }
}
