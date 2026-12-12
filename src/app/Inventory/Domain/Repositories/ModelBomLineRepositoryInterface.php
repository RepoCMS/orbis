<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use DateTimeImmutable;

interface ModelBomLineRepositoryInterface
{
    public function findById(ModelBomLineIdValueObject $id): ?ModelBomLine;

    /**
     * @return ModelBomLine[]
     */
    public function findEffective(
        DateTimeImmutable $asOf,
        ?BomScopeType $scopeType = null,
        ?string $atmModelId = null,
        ?string $modelFamily = null,
        ?string $moduleType = null,
        ?string $moduleNodeId = null,
        ?string $positionCode = null,
    ): array;

    public function save(ModelBomLine $line): void;
}
