<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartInstanceStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_instance_status';
    }

    protected function getEnumClass(): string
    {
        return PartInstanceStatus::class;
    }
}
