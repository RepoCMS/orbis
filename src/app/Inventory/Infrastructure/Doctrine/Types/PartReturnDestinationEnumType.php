<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartReturnDestination;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartReturnDestinationEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_return_destination';
    }

    protected function getEnumClass(): string
    {
        return PartReturnDestination::class;
    }
}
