<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartLifecycleEventIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartLifecycleEventIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_lifecycle_event_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartLifecycleEventIdValueObject::class;
    }
}
