<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartLifecycleEventType;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartLifecycleEventTypeEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_lifecycle_event_type';
    }

    protected function getEnumClass(): string
    {
        return PartLifecycleEventType::class;
    }
}
