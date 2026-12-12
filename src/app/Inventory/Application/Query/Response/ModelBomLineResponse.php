<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\ModelBomLine;

final readonly class ModelBomLineResponse
{
    public function __construct(
        public string $id,
        public string $scopeType,
        public ?string $atmModelId,
        public ?string $modelFamily,
        public ?string $moduleType,
        public ?string $moduleNodeId,
        public ?string $modulePath,
        public ?string $positionCode,
        public string $partProductId,
        public ?string $partNumber,
        public ?string $partLabel,
        public int $quantity,
        public bool $optional,
        public bool $consumable,
        public string $effectiveFrom,
        public ?string $effectiveTo,
        public string $source,
        public ?string $sourceVersion,
        public ?int $sourcePage,
    ) {
    }

    public static function fromEntity(ModelBomLine $line, ?string $partNumber = null): self
    {
        return new self(
            id: (string) $line->id(),
            scopeType: $line->scopeType()->value,
            atmModelId: $line->atmModelId(),
            modelFamily: $line->modelFamily(),
            moduleType: $line->moduleType(),
            moduleNodeId: $line->moduleNodeId(),
            modulePath: $line->modulePath(),
            positionCode: $line->positionCode(),
            partProductId: (string) $line->partProductId(),
            partNumber: $partNumber,
            partLabel: $line->partLabel(),
            quantity: $line->quantity(),
            optional: $line->optional(),
            consumable: $line->consumable(),
            effectiveFrom: $line->effectiveFrom()->format('Y-m-d'),
            effectiveTo: $line->effectiveTo()?->format('Y-m-d'),
            source: $line->source()->value,
            sourceVersion: $line->sourceVersion(),
            sourcePage: $line->sourcePage(),
        );
    }
}
