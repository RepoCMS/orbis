<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartNumberStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartNumberStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_number_status';
    }

    protected function getEnumClass(): string
    {
        return PartNumberStatus::class;
    }
}
