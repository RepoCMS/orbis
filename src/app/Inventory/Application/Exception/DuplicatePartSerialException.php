<?php

declare(strict_types=1);

namespace App\Inventory\Application\Exception;

use App\Shared\Exceptions\ApplicationException;

final class DuplicatePartSerialException extends ApplicationException
{
    public static function withSerial(string $serial): self
    {
        return new self(sprintf('Ya existe una parte con el serial "%s".', $serial));
    }
}
