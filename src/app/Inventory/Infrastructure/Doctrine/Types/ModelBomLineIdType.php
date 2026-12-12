<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class ModelBomLineIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'model_bom_line_id';
    }

    protected function getValueObjectClass(): string
    {
        return ModelBomLineIdValueObject::class;
    }
}
