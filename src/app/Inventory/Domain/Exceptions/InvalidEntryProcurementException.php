<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntryProcurementException extends DomainException
{
    public static function invalidCurrency(): self
    {
        return new self('La moneda debe ser un código ISO 4217 de tres letras.');
    }

    public static function invalidExchangeRate(): self
    {
        return new self('El tipo de cambio debe ser mayor que cero y tener hasta seis decimales.');
    }

    public static function receivedAtInFuture(): self
    {
        return new self('La fecha de recepción no puede ser futura.');
    }

    public static function textTooLong(string $field, int $maxLength): self
    {
        return new self(sprintf('%s no puede superar %d caracteres.', $field, $maxLength));
    }

    public static function invalidEvidenceId(): self
    {
        return new self('Los identificadores de evidencia deben ser texto no vacío.');
    }
}
