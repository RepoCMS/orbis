<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class CostLayerNotFoundException extends ApplicationException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('Capa de costo con ID "%s" no encontrada.', $id));
    }

    public static function withoutLayers(string $entryId): self
    {
        return new self(sprintf('La entrada "%s" no tiene capas de costo para asignar.', $entryId));
    }
}
