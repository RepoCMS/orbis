<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

interface PartInstallationRepositoryInterface
{
    public function findById(PartInstallationIdValueObject $id): ?PartInstallation;

    public function findActiveByPartInstance(PartInstanceIdValueObject $partInstanceId): ?PartInstallation;

    public function findActiveByPosition(
        string $terminalAssignmentId,
        string $modulePath,
        ?string $positionCode,
    ): ?PartInstallation;

    /** @return PartInstallation[] */
    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array;

    /** @return PartInstallation[] */
    public function findByTerminalAssignment(
        string $terminalAssignmentId,
        ?string $modulePath = null,
        ?string $positionCode = null,
        bool $includeHistory = true,
    ): array;

    public function save(PartInstallation $installation): void;
}
