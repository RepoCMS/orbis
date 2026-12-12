<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntrySourceException extends DomainException
{
    public static function required(): self
    {
        return new self('El origen de la entrada es obligatorio.');
    }

    public static function invalid(string $sourceType): self
    {
        return new self(sprintf('El origen de entrada "%s" no es válido.', $sourceType));
    }

    public static function purchaseOrderRequired(): self
    {
        return new self('Las entradas con origen "purchase_order" requieren una orden de compra.');
    }

    public static function purchaseOrderNotAllowed(): self
    {
        return new self('Solo las entradas con origen "purchase_order" pueden asociarse a una orden de compra.');
    }

    public static function originReferenceRequired(string $sourceType): self
    {
        return new self(sprintf('Las entradas con origen "%s" requieren una referencia de origen.', $sourceType));
    }

    public static function originReferenceTooLong(int $maxLength): self
    {
        return new self(sprintf('La referencia de origen no puede superar %d caracteres.', $maxLength));
    }

    public static function purchaseOrderItemRequired(): self
    {
        return new self('Las entradas con orden de compra requieren una línea de OC en cada ítem.');
    }

    public static function purchaseOrderItemNotAllowed(): self
    {
        return new self('Las entradas sin orden de compra no pueden asociar líneas de OC.');
    }

    public static function purchaseOrderItemMismatch(): self
    {
        return new self('La línea de OC no pertenece a la orden de compra de la entrada.');
    }

    public static function productMismatch(): self
    {
        return new self('El producto del ítem no coincide con el producto de la línea de OC.');
    }

    public static function procurementNotAllowed(): self
    {
        return new self('Solo las entradas con origen "purchase_order" admiten datos de compra.');
    }
}
