<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\EntrySourceType;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class EntrySourceTypeEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_entry_source_type';
    }

    protected function getEnumClass(): string
    {
        return EntrySourceType::class;
    }
}
