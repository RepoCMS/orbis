<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;

interface PartInstanceRepositoryInterface
{
    public function findById(PartInstanceIdValueObject $id): ?PartInstance;

    public function findBySerial(string $serial): ?PartInstance;

    public function findBySourceSerializedStock(SerializedStockIdValueObject $stockId): ?PartInstance;

    /** @return PartInstance[] */
    public function findByStatus(PartInstanceStatus $status): array;

    /** @return PartInstance[] */
    public function findAll(?int $limit = null): array;

    /** @return PartInstance[] */
    public function findDueForReplacement(int $limit = 100): array;

    public function save(PartInstance $partInstance): void;
}
