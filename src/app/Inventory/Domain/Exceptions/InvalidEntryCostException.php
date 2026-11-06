<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntryCostException extends DomainException
{
    public static function invalidFormat(string $field): self
    {
        return new self(sprintf('El campo %s debe ser un monto no negativo con hasta 2 decimales.', $field));
    }

    public static function tooLarge(string $field): self
    {
        return new self(sprintf('El campo %s supera el máximo permitido.', $field));
    }
}
