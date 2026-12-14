<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class StandbyPeriodIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'standby_period_id';
    }

    protected function getValueObjectClass(): string
    {
        return StandbyPeriodIdValueObject::class;
    }
}
