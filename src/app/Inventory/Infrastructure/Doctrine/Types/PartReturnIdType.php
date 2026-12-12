<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartReturnIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartReturnIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_return_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartReturnIdValueObject::class;
    }
}
