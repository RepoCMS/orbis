<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartInstallation;
use DateTimeImmutable;

final readonly class PartInstallationResponse
{
    /** @param list<string> $evidenceIds */
    public function __construct(
        public string $id,
        public ?string $partInstanceId,
        public string $terminalAssignmentId,
        public ?string $moduleNodeId,
        public string $modulePath,
        public ?string $positionCode,
        public ?string $partNumberRevisionId,
        public ?string $partNumberSnapshot,
        public ?string $partSerialSnapshot,
        public string $source,
        public string $status,
        public string $installedAt,
        public int $fieldDays,
        public string $installedBy,
        public ?string $ticketId,
        public ?string $removedAt,
        public ?string $removedBy,
        public ?string $removalReason,
        public array $evidenceIds,
    ) {
    }

    public static function fromEntity(PartInstallation $installation): self
    {
        return new self(
            id:                   (string) $installation->id(),
            partInstanceId:       $installation->partInstanceId() !== null ? (string) $installation->partInstanceId() : null,
            terminalAssignmentId: $installation->terminalAssignmentId(),
            moduleNodeId:         $installation->moduleNodeId(),
            modulePath:           $installation->modulePath(),
            positionCode:         $installation->positionCode(),
            partNumberRevisionId: $installation->partNumberRevisionId() !== null ? (string) $installation->partNumberRevisionId() : null,
            partNumberSnapshot:   $installation->partNumberSnapshot(),
            partSerialSnapshot:   $installation->partSerialSnapshot(),
            source:               $installation->source()->value,
            status:               $installation->status()->value,
            installedAt:          $installation->installedAt()->format('Y-m-d H:i:s'),
            fieldDays:            self::fieldDays($installation),
            installedBy:          (string) $installation->installedBy(),
            ticketId:             $installation->ticketId(),
            removedAt:            $installation->removedAt()?->format('Y-m-d H:i:s'),
            removedBy:            $installation->removedBy() !== null ? (string) $installation->removedBy() : null,
            removalReason:        $installation->removalReason(),
            evidenceIds:          $installation->evidenceIds(),
        );
    }

    private static function fieldDays(PartInstallation $installation): int
    {
        $end = $installation->removedAt() ?? new DateTimeImmutable();
        if ($end <= $installation->installedAt()) {
            return 0;
        }

        return (int) $installation->installedAt()->diff($end)->days;
    }
}
