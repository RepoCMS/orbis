<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartNumberRevisionIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_number_revision_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartNumberRevisionIdValueObject::class;
    }
}
