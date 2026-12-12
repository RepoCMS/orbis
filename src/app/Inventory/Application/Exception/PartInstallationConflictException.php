<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class PartInstallationConflictException extends ApplicationException
{
    public static function partAlreadyInstalled(string $partInstanceId): self
    {
        return new self(sprintf('La parte "%s" ya tiene una instalación activa.', $partInstanceId));
    }

    public static function positionOccupied(string $terminalAssignmentId, string $modulePath, ?string $positionCode): self
    {
        return new self(sprintf(
            'La posición "%s/%s/%s" ya tiene una parte activa.',
            $terminalAssignmentId,
            $modulePath,
            $positionCode ?? '-',
        ));
    }
}
