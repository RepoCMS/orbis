<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidCostLayerException extends DomainException
{
    public static function invalidQuantity(): self
    {
        return new self('La cantidad de la capa de costo debe ser mayor que cero.');
    }

    public static function insufficientRemaining(int $remaining, int $requested): self
    {
        return new self(sprintf('La capa solo tiene %d unidades disponibles; se solicitaron %d.', $remaining, $requested));
    }

    public static function invalidAmount(string $field): self
    {
        return new self(sprintf('El campo %s debe ser un monto no negativo con hasta 2 decimales.', $field));
    }

    public static function invalidExchangeRate(): self
    {
        return new self('El tipo de cambio debe ser mayor que cero y tener hasta 6 decimales.');
    }

    public static function receiptRequiresEntry(): self
    {
        return new self('Una capa de recepción o ajuste requiere entryId y entryItemId.');
    }

    public static function sourceDoesNotAllowEntry(): self
    {
        return new self('Una capa de apertura o manual no permite entryId ni entryItemId.');
    }

    public static function invalidCurrency(): self
    {
        return new self('La moneda debe ser un código ISO 4217 de 3 letras.');
    }
}
