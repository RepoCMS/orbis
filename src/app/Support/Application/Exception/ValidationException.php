<?php

declare(strict_types=1);

namespace App\Support\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class ValidationException extends ApplicationException
{
    /** @param array<string, string> $errors */
    public static function withErrors(array $errors): self
    {
        $exception = new self('Los datos enviados no son válidos.');
        $exception->context = ['errors' => $errors];

        return $exception;
    }

    public static function withMessage(string $message): self
    {
        return new self($message);
    }
}
