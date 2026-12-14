<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain\ValueObjects;

use App\Shared\Domain\ValueObjects\PhoneNumberValueObject;
use App\Shared\Exceptions\PhoneNumberException;
use PHPUnit\Framework\TestCase;

final class PhoneNumberValueObjectTest extends TestCase
{
    public function testAcceptsValidPhoneNumber(): void
    {
        $vo = new PhoneNumberValueObject('0991234567');

        self::assertSame('0991234567', (string) $vo);
    }

    public function testTrimsWhitespace(): void
    {
        $vo = new PhoneNumberValueObject('  0991234567  ');

        self::assertSame('0991234567', (string) $vo);
    }

    public function testRejectsEmptyPhoneNumber(): void
    {
        $this->expectException(PhoneNumberException::class);

        new PhoneNumberValueObject('');
    }

    public function testRejectsPhoneNumberNotStartingWith09(): void
    {
        $this->expectException(PhoneNumberException::class);

        new PhoneNumberValueObject('1234567890');
    }

    public function testRejectsPhoneNumberWithWrongLength(): void
    {
        $this->expectException(PhoneNumberException::class);

        new PhoneNumberValueObject('099123456');
    }

    public function testRejectsPhoneNumberWithNonDigits(): void
    {
        $this->expectException(PhoneNumberException::class);

        new PhoneNumberValueObject('09912A4567');
    }

    public function testFromStringFactory(): void
    {
        $vo = PhoneNumberValueObject::fromString('0991234567');

        self::assertSame('0991234567', (string) $vo);
    }
}
