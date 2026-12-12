<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Exceptions;

use App\Shared\Exceptions\DomainException;

final class RepairLimitReachedException extends DomainException
{
    public static function forPart(string $partInstanceId, int $limit): self
    {
        return new self(sprintf(
            'Repair limit reached for part "%s" (max %d). An authorized override is required.',
            $partInstanceId,
            $limit,
        ));
    }
}
