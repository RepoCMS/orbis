<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntryItemQuantityException extends DomainException
{
    public static function mustBePositive(): self
    {
        return new self('La cantidad del ítem de entrada debe ser mayor que cero.');
    }
}
