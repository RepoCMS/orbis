<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class PartNumberRevisionNotFoundException extends ApplicationException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('Revisión de número de parte con ID "%s" no encontrada.', $id));
    }

    public static function forProduct(string $productId): self
    {
        return new self(sprintf('El producto "%s" no tiene una revisión activa.', $productId));
    }
}
