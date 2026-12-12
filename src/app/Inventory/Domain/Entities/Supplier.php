<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;

final class Supplier
{
    private function __construct(
        private SupplierIdValueObject $id,
        private string $code,
        private string $name,
        private ?string $country,
        private string $currency,
        private ?string $paymentTerms,
        private bool $active,
        private \DateTimeImmutable $createdAt,
        private \DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        SupplierIdValueObject $id,
        string $code,
        string $name,
        ?string $country = null,
        string $currency = 'USD',
        ?string $paymentTerms = null,
    ): self {
        $now = new \DateTimeImmutable();

        return new self(
            id: $id,
            code: self::normalizeCode($code),
            name: self::normalizeName($name),
            country: self::normalizeOptional($country, 80, 'Supplier country'),
            currency: self::normalizeCurrency($currency),
            paymentTerms: self::normalizeOptional($paymentTerms, 100, 'Supplier payment terms'),
            active: true,
            createdAt: $now,
            updatedAt: $now,
        );
    }

    public function id(): SupplierIdValueObject
    {
        return $this->id;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function country(): ?string
    {
        return $this->country;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function paymentTerms(): ?string
    {
        return $this->paymentTerms;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function update(
        string $name,
        ?string $country,
        string $currency,
        ?string $paymentTerms,
    ): void {
        $this->name = self::normalizeName($name);
        $this->country = self::normalizeOptional($country, 80, 'Supplier country');
        $this->currency = self::normalizeCurrency($currency);
        $this->paymentTerms = self::normalizeOptional($paymentTerms, 100, 'Supplier payment terms');
        $this->touch();
    }

    public function activate(): void
    {
        $this->active = true;
        $this->touch();
    }

    public function deactivate(): void
    {
        $this->active = false;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    private static function normalizeCode(string $code): string
    {
        $normalized = strtoupper(trim($code));

        if ($normalized === '' || strlen($normalized) > 50) {
            throw new InventoryDomainException('Supplier code must be between 1 and 50 characters.');
        }

        return $normalized;
    }

    private static function normalizeName(string $name): string
    {
        $normalized = trim($name);

        if ($normalized === '' || mb_strlen($normalized) > 150) {
            throw new InventoryDomainException('Supplier name must be between 1 and 150 characters.');
        }

        return $normalized;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        if (!preg_match('/^[A-Z]{3}$/', $normalized)) {
            throw new InventoryDomainException('Supplier currency must be a three-letter ISO 4217 code.');
        }

        return $normalized;
    }

    private static function normalizeOptional(?string $value, int $maxLength, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) > $maxLength) {
            throw new InventoryDomainException(sprintf('%s cannot exceed %d characters.', $field, $maxLength));
        }

        return $normalized;
    }
}
