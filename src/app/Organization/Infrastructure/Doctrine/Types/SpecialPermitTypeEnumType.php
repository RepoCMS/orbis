<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Doctrine\Types;

use App\Organization\Domain\Enums\SpecialPermitType;
use App\Shared\Infrastructure\Doctrine\Types\AbstractStringEnumType;

final class SpecialPermitTypeEnumType extends AbstractStringEnumType
{
    public function getName(): string
    {
        return 'special_permit_type';
    }

    protected function getEnumClass(): string
    {
        return SpecialPermitType::class;
    }
}
