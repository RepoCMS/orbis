<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class PartInstallationStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_part_installation_status';
    }

    protected function getEnumClass(): string
    {
        return PartInstallationStatus::class;
    }
}
