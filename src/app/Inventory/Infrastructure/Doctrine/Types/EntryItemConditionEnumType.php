<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\EntryItemCondition;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class EntryItemConditionEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_entry_item_condition';
    }

    protected function getEnumClass(): string
    {
        return EntryItemCondition::class;
    }
}
