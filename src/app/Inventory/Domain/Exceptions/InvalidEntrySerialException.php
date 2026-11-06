<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntrySerialException extends DomainException
{
    public static function required(): self
    {
        return new self('El producto es serializado y requiere al menos un número de serie.');
    }

    public static function notAllowed(): self
    {
        return new self('El producto es no serializado y no admite números de serie.');
    }

    public static function duplicateInRequest(string $serial): self
    {
        return new self(sprintf('El número de serie "%s" está repetido en la solicitud.', $serial));
    }
}
