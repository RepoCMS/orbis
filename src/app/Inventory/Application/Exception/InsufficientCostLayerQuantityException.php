<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class InsufficientCostLayerQuantityException extends ApplicationException
{
    public static function forProduct(string $productId, int $available, int $requested): self
    {
        return new self(sprintf(
            'Capas FIFO insuficientes para el producto "%s". Disponible: %d, solicitado: %d.',
            $productId,
            $available,
            $requested,
        ));
    }
}
