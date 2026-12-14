<?php

declare(strict_types=1);

namespace App\Organization\Domain\ValueObjects;

use App\Organization\Domain\Exceptions\VacationPeriodIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class VacationPeriodIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new VacationPeriodIdException('Formato de ULID inválido para VacationPeriodId.');
    }
}
