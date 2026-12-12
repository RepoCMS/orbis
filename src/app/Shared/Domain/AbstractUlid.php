<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use App\Shared\Exceptions\DomainException;

abstract readonly class AbstractUlid
{
    //private const ULID_PATTERN = '/^[0-9A-HJKMNP-TV-Z]{26}$/';

    private const ULID_PATTERN = '/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/';

    private string $id;

    public function __construct(string $id)
    {
        $normalized = strtoupper(trim($id));

        if (!preg_match(self::ULID_PATTERN, $normalized)) {
            throw static::invalidIdException();
        }

        $this->id = $normalized;
    }

    public static function fromString(string $id): static
    {
        return new static($id);
    }

    public function __toString(): string
    {
        return $this->id;
    }

    public function equals(object $other): bool
    {
        return $other instanceof static && (string) $other === $this->id;
    }

    public function timestamp(): \DateTimeImmutable
    {
        $milliseconds = (int) hexdec(substr($this->id, 0, 10));

        return (new \DateTimeImmutable('@' . intdiv($milliseconds, 1000)))
            ->setTimezone(new \DateTimeZone('UTC'));
    }

    abstract protected static function invalidIdException(): DomainException;
}
