<?php

declare(strict_types=1);

namespace App\Organization\Application\Command\CancelSpecialPermitRequest;

final readonly class CancelSpecialPermitRequestCommand
{
    public function __construct(
        public string $requestId,
    ) {
    }
}
