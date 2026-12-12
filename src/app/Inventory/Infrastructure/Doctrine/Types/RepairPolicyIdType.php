<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Doctrine\Types;

use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class RepairPolicyIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'repair_policy_id';
    }

    protected function getValueObjectClass(): string
    {
        return RepairPolicyIdValueObject::class;
    }
}
