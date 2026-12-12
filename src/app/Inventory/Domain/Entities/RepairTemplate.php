<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Entities;

use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;

final class RepairTemplate
{
    private function __construct(
        private RepairTemplateIdValueObject $id,
        private string $code,
        private string $name,
        private ?ProductIdValueObject $appliesToProductId,
        private ?string $appliesToModelId,
        private ?string $moduleType,
        private ?string $diagnosisCode,
        private bool $active,
    ) {
    }

    public static function register(
        RepairTemplateIdValueObject $id,
        string $code,
        string $name,
        ?ProductIdValueObject $appliesToProductId = null,
        ?string $appliesToModelId = null,
        ?string $moduleType = null,
        ?string $diagnosisCode = null,
        bool $active = true,
    ): self {
        $code = trim($code);
        $name = trim($name);

        if ($code === '') {
            throw new InventoryDomainException('Repair template code cannot be empty.');
        }

        if ($name === '') {
            throw new InventoryDomainException('Repair template name cannot be empty.');
        }

        $appliesToModelId = self::trimOrNull($appliesToModelId);
        $moduleType = self::trimOrNull($moduleType);
        $diagnosisCode = self::trimOrNull($diagnosisCode);

        if ($appliesToProductId === null && $appliesToModelId === null && $moduleType === null && $diagnosisCode === null) {
            throw new InventoryDomainException('A repair template must define at least one scope.');
        }

        return new self(
            id: $id,
            code: $code,
            name: $name,
            appliesToProductId: $appliesToProductId,
            appliesToModelId: $appliesToModelId,
            moduleType: $moduleType,
            diagnosisCode: $diagnosisCode,
            active: $active,
        );
    }

    public function id(): RepairTemplateIdValueObject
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

    public function appliesToProductId(): ?ProductIdValueObject
    {
        return $this->appliesToProductId;
    }

    public function appliesToModelId(): ?string
    {
        return $this->appliesToModelId;
    }

    public function moduleType(): ?string
    {
        return $this->moduleType;
    }

    public function diagnosisCode(): ?string
    {
        return $this->diagnosisCode;
    }

    public function active(): bool
    {
        return $this->active;
    }

    public function update(?string $name = null, ?bool $active = null): void
    {
        if ($name !== null) {
            $name = trim($name);
            if ($name === '') {
                throw new InventoryDomainException('Repair template name cannot be empty.');
            }
            $this->name = $name;
        }

        if ($active !== null) {
            $this->active = $active;
        }
    }

    private static function trimOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
