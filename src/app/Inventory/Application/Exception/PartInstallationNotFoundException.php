<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class PartInstallationNotFoundException extends ApplicationException
{
    public static function withId(string $id): self
    {
        return new self(sprintf('Instalación de parte con ID "%s" no encontrada.', $id));
    }

    public static function activeForPart(string $partInstanceId): self
    {
        return new self(sprintf('La parte "%s" no tiene una instalación activa.', $partInstanceId));
    }
}
