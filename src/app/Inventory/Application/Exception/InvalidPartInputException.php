<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class InvalidPartInputException extends ApplicationException
{
    public static function invalidEnum(string $field, string $value): self
    {
        return new self(sprintf('Valor inválido para "%s": "%s".', $field, $value));
    }

    public static function invalidDate(string $field, string $value): self
    {
        return new self(sprintf('Fecha inválida para "%s": "%s".', $field, $value));
    }
}
