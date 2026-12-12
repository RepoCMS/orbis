<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\Enums\RepairResult;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class RepairResultEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'inventory_repair_result';
    }

    protected function getEnumClass(): string
    {
        return RepairResult::class;
    }
}
