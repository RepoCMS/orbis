<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntryReferenceException extends DomainException
{
    public static function empty(): self
    {
        return new self('La referencia de la entrada es obligatoria.');
    }

    public static function tooLong(int $maxLength): self
    {
        return new self(sprintf('La referencia de la entrada no puede superar %d caracteres.', $maxLength));
    }
}
