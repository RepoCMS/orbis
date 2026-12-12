<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidEntryItemNotesException extends DomainException
{
    public static function tooLong(int $maxLength): self
    {
        return new self(sprintf('Las notas del ítem no pueden superar %d caracteres.', $maxLength));
    }
}
