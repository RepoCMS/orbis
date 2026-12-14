<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Shared\Infrastructure\Doctrine\Types\AbstractUlidType;

final class SpecialPermitRequestIdType extends AbstractUlidType
{
    public function getName(): string
    {
        return 'special_permit_request_id';
    }

    protected function getValueObjectClass(): string
    {
        return SpecialPermitRequestIdValueObject::class;
    }
}
