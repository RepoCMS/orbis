<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Repositories;

use App\Inventory\Domain\Entities\PartLifecycleEvent;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use DateTimeImmutable;

interface PartLifecycleEventRepositoryInterface
{
    /** @return PartLifecycleEvent[] */
    public function findByPartInstance(PartInstanceIdValueObject $partInstanceId): array;

    /** @return PartLifecycleEvent[] */
    public function findByTerminalAssignment(
        string $terminalAssignmentId,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?string $partInstanceId = null,
        ?string $modulePath = null,
    ): array;

    public function save(PartLifecycleEvent $event): void;
}
