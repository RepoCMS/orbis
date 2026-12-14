<?php

declare(strict_types=1);

namespace App\Organization\Domain\ValueObjects;

use App\Organization\Domain\Exceptions\SpecialPermitRequestIdException;
use App\Shared\Domain\AbstractUlid;
use App\Shared\Exceptions\DomainException;

final readonly class SpecialPermitRequestIdValueObject extends AbstractUlid
{
    protected static function invalidIdException(): DomainException
    {
        return new SpecialPermitRequestIdException('Formato de ULID inválido para SpecialPermitRequestId.');
    }
}
