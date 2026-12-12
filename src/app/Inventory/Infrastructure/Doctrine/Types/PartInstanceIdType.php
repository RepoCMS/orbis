<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartInstanceIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_instance_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartInstanceIdValueObject::class;
    }
}
