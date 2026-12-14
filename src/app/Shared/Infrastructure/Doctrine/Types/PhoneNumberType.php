<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine\Types;

use App\Shared\Domain\ValueObjects\PhoneNumberValueObject;

final class PhoneNumberType extends AbstractStringValueObjectType
{
    public function getName(): string
    {
        return 'phone_number';
    }

    protected function getValueObjectClass(): string
    {
        return PhoneNumberValueObject::class;
    }
}
