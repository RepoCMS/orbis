<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartNumberSource;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartNumberSourceEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_number_source';
    }

    protected function getEnumClass(): string
    {
        return PartNumberSource::class;
    }
}
