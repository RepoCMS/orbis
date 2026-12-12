<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Domain\Exceptions\InvalidEntryProcurementException;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use DateTimeImmutable;

/**
 * Extensión 1:1 de una Entry de compra con los datos de factura, moneda y evidencias.
 * No tiene ciclo de vida propio: existe mientras exista la Entry.
 */
final class EntryProcurement
{
    private const CURRENCY_PATTERN = '/^[A-Z]{3}$/';
    private const EXCHANGE_RATE_PATTERN = '/^\d{1,12}(\.\d{1,6})?$/';
    private const TEXT_MAX_LENGTH = 255;
    private const NOTES_MAX_LENGTH = 500;
    private const EVIDENCE_ID_MAX_LENGTH = 100;

    private function __construct(
        private EntryIdValueObject $entryId,
        private ?string $supplierInvoice,
        private ?string $packingList,
        private string $currency,
        private string $exchangeRate,
        private DateTimeImmutable $receivedAt,
        private UserIdValueObject $receivedBy,
        private array $evidenceIds,
        private ?string $notes,
        private DateTimeImmutable $createdAt,
        private DateTimeImmutable $updatedAt,
    ) {
    }

    public static function create(
        EntryIdValueObject $entryId,
        ?string $supplierInvoice,
        ?string $packingList,
        string $currency,
        string $exchangeRate,
        DateTimeImmutable $receivedAt,
        UserIdValueObject $receivedBy,
        array $evidenceIds = [],
        ?string $notes = null,
    ): self {
        $now = new DateTimeImmutable();

        return new self(
            entryId: $entryId,
            supplierInvoice: self::normalizeText($supplierInvoice, 'La factura del proveedor', self::TEXT_MAX_LENGTH),
            packingList: self::normalizeText($packingList, 'El packing list', self::TEXT_MAX_LENGTH),
            currency: self::normalizeCurrency($currency),
            exchangeRate: self::normalizeExchangeRate($exchangeRate),
            receivedAt: self::normalizeReceivedAt($receivedAt),
            receivedBy: $receivedBy,
            evidenceIds: self::normalizeEvidenceIds($evidenceIds),
            notes: self::normalizeText($notes, 'Las notas', self::NOTES_MAX_LENGTH),
            createdAt: $now,
            updatedAt: $now,
        );
    }

    public function update(
        ?string $supplierInvoice,
        ?string $packingList,
        string $currency,
        string $exchangeRate,
        DateTimeImmutable $receivedAt,
        UserIdValueObject $receivedBy,
        array $evidenceIds = [],
        ?string $notes = null,
    ): void {
        $this->supplierInvoice = self::normalizeText($supplierInvoice, 'La factura del proveedor', self::TEXT_MAX_LENGTH);
        $this->packingList = self::normalizeText($packingList, 'El packing list', self::TEXT_MAX_LENGTH);
        $this->currency = self::normalizeCurrency($currency);
        $this->exchangeRate = self::normalizeExchangeRate($exchangeRate);
        $this->receivedAt = self::normalizeReceivedAt($receivedAt);
        $this->receivedBy = $receivedBy;
        $this->evidenceIds = self::normalizeEvidenceIds($evidenceIds);
        $this->notes = self::normalizeText($notes, 'Las notas', self::NOTES_MAX_LENGTH);
        $this->updatedAt = new DateTimeImmutable();
    }

    public function entryId(): EntryIdValueObject
    {
        return $this->entryId;
    }

    public function supplierInvoice(): ?string
    {
        return $this->supplierInvoice;
    }

    public function packingList(): ?string
    {
        return $this->packingList;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function exchangeRate(): string
    {
        return $this->exchangeRate;
    }

    public function receivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function receivedBy(): UserIdValueObject
    {
        return $this->receivedBy;
    }

    /** @return string[] */
    public function evidenceIds(): array
    {
        return $this->evidenceIds;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function normalizeCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        if (preg_match(self::CURRENCY_PATTERN, $normalized) !== 1) {
            throw InvalidEntryProcurementException::invalidCurrency();
        }

        return $normalized;
    }

    private static function normalizeExchangeRate(string $exchangeRate): string
    {
        $normalized = trim($exchangeRate);

        if (preg_match(self::EXCHANGE_RATE_PATTERN, $normalized) !== 1) {
            throw InvalidEntryProcurementException::invalidExchangeRate();
        }

        [$integer, $decimal] = array_pad(explode('.', $normalized, 2), 2, '');
        $integer = ltrim($integer, '0');

        if ($integer === '') {
            $integer = '0';
        }

        $normalizedRate = $integer . '.' . str_pad($decimal, 6, '0');

        if ((float) $normalizedRate <= 0.0) {
            throw InvalidEntryProcurementException::invalidExchangeRate();
        }

        return $normalizedRate;
    }

    private static function normalizeReceivedAt(DateTimeImmutable $receivedAt): DateTimeImmutable
    {
        $normalized = $receivedAt->setTime(0, 0);

        if ($normalized->format('Y-m-d') > (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw InvalidEntryProcurementException::receivedAtInFuture();
        }

        return $normalized;
    }

    /** @param array<mixed> $evidenceIds
     *  @return string[]
     */
    private static function normalizeEvidenceIds(array $evidenceIds): array
    {
        $normalized = [];

        foreach ($evidenceIds as $evidenceId) {
            if (!is_string($evidenceId)) {
                throw InvalidEntryProcurementException::invalidEvidenceId();
            }

            $value = trim($evidenceId);

            if ($value === '' || mb_strlen($value) > self::EVIDENCE_ID_MAX_LENGTH) {
                throw InvalidEntryProcurementException::invalidEvidenceId();
            }

            if (!in_array($value, $normalized, true)) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }

    private static function normalizeText(?string $value, string $field, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (mb_strlen($normalized) > $maxLength) {
            throw InvalidEntryProcurementException::textTooLong($field, $maxLength);
        }

        return $normalized;
    }
}
