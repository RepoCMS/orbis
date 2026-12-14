<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class SpecialPermitRequestStatusEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'special_permit_request_status';
    }

    protected function getEnumClass(): string
    {
        return SpecialPermitRequestStatus::class;
    }
}
