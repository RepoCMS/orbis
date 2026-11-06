<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class InvalidPurchaseOrderReceiptException extends DomainException
{
    public static function mustBePositive(): self
    {
        return new self('La cantidad a recibir debe ser mayor que cero.');
    }
}
