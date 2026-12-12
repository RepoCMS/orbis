<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class SupplierIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'supplier_id';
    }

    protected function getValueObjectClass(): string
    {
        return SupplierIdValueObject::class;
    }
}
