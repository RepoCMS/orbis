<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class PurchaseOrderNotReceivableException extends ApplicationException
{
    public static function cancelled(string $reference): self
    {
        return new self(sprintf('La orden de compra "%s" está cancelada y no puede recibir stock.', $reference));
    }

    public static function notOpen(string $reference): self
    {
        return new self(sprintf('La orden de compra "%s" no está abierta para recibir stock.', $reference));
    }

    public static function missing(string $id): self
    {
        return new self(sprintf('La orden de compra o su línea con ID "%s" ya no está disponible.', $id));
    }
}
