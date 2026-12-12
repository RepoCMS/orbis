<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class SupplierNotFoundException extends ApplicationException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('Proveedor con ID "%s" no encontrado.', $id));
    }
}
