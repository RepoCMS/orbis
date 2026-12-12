<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class DuplicateSourceStockException extends ApplicationException
{
    public static function withStockId(string $stockId): self
    {
        return new self(sprintf('El stock serializado "%s" ya está vinculado a una parte.', $stockId));
    }
}
