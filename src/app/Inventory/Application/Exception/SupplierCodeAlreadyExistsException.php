<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class SupplierCodeAlreadyExistsException extends ApplicationException
{
    public static function withCode(string $code): self
    {
        return new self(sprintf('Ya existe un proveedor con el código "%s".', $code));
    }
}
