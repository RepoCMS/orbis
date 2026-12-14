<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class VacationPeriodIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'vacation_period_id';
    }

    protected function getValueObjectClass(): string
    {
        return VacationPeriodIdValueObject::class;
    }
}
