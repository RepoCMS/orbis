<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class PartInstallationIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'part_installation_id';
    }

    protected function getValueObjectClass(): string
    {
        return PartInstallationIdValueObject::class;
    }
}
