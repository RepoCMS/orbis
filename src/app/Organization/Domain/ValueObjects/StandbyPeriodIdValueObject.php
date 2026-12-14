<?php

declare(strict_types=1);

namespace App\Organization\Domain\ValueObjects;

use App\Organization\Domain\Exceptions\StandbyPeriodIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class StandbyPeriodIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new StandbyPeriodIdException('Formato de ULID inválido para StandbyPeriodId.');
    }
}
