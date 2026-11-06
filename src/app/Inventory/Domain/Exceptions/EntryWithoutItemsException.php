<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class EntryWithoutItemsException extends DomainException
{
    public static function cannotConfirm(string $reference): self
    {
        return new self(sprintf('La entrada "%s" no tiene ítems para confirmar.', $reference));
    }
}
