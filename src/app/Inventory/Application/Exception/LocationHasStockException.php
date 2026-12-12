<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class LocationHasStockException extends ApplicationException
{
    public static function cannotDelete(int $serialized, int $nonserialized, bool $pendingMovements): self
    {
        $parts = [];

        if ($serialized > 0) {
            $parts[] = sprintf('%d serializado(s)', $serialized);
        }

        if ($nonserialized > 0) {
            $parts[] = sprintf('%d no serializado(s)', $nonserialized);
        }

        if ($pendingMovements) {
            $parts[] = 'movimientos pendientes';
        }

        return new self(sprintf(
            'No se puede eliminar la ubicación porque tiene %s. Reubique o vacíe el stock antes de eliminarla.',
            implode(', ', $parts),
        ));
    }
}
