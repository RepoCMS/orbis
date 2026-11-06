<?php

declare(strict_types=1);

namespace App\Support\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class TicketScopeConflictException extends ApplicationException
{
    public static function noScope(): self
    {
        return new self('No tienes un alcance de tickets asignado.');
    }

    public static function cannotFilterBy(string $filter): self
    {
        return new self(sprintf('No puedes filtrar tickets por %s.', $filter));
    }

    public static function outsideScope(): self
    {
        return new self('El ticket está fuera de tu alcance.');
    }
}
