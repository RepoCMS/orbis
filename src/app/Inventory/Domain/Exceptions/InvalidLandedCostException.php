<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidLandedCostException extends DomainException
{
    public static function invalidAmount(): self
    {
        return new self('El monto del costo de importación debe ser mayor que cero.');
    }

    public static function invalidCurrency(): self
    {
        return new self('La moneda debe ser un código ISO 4217 de 3 letras.');
    }

    public static function invalidExchangeRate(): self
    {
        return new self('El tipo de cambio debe ser mayor que cero y tener hasta 6 decimales.');
    }

    public static function notDraft(): self
    {
        return new self('Solo un costo de importación en borrador puede asignarse.');
    }

    public static function alreadyCancelled(): self
    {
        return new self('El costo de importación está cancelado y no puede modificarse.');
    }
}
