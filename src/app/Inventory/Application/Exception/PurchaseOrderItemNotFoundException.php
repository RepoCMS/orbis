<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class PurchaseOrderItemNotFoundException extends ApplicationException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('Línea de orden de compra con ID "%s" no encontrada.', $id));
    }
}
