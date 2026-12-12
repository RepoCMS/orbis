<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\Repair;
use App\Inventory\Domain\Enums\RepairStatus;

final readonly class RepairResponse
{
    public function __construct(
        public string $id,
        public ?string $serializedStockId,
        public ?string $partInstanceId,
        public string $laboratoryId,
        public string $assignedById,
        public ?string $technicianId,
        public string $status,
        public string $statusLabel,
        public ?string $notes,
        public int $repairNumber,
        public ?string $diagnosis,
        public ?string $actions,
        public ?string $tests,
        public string $result,
        public ?string $cost,
        public ?string $approvedBy,
        public string $createdAt,
        public ?string $startedAt,
        public ?string $completedAt,
    ) {
    }

    public static function fromEntity(Repair $repair): self
    {
        $statusLabel = match ($repair->status()) {
            RepairStatus::PENDING      => 'Pendiente',
            RepairStatus::IN_PROGRESS  => 'En proceso',
            RepairStatus::COMPLETED    => 'Completada',
            RepairStatus::UNREPAIRABLE => 'Irreparable',
        };

        return new self(
            id:                (string) $repair->id(),
            serializedStockId: $repair->serializedStockId() !== null ? (string) $repair->serializedStockId() : null,
            partInstanceId:    $repair->partInstanceId() !== null ? (string) $repair->partInstanceId() : null,
            laboratoryId:      (string) $repair->laboratoryId(),
            assignedById:      (string) $repair->assignedById(),
            technicianId:      $repair->technicianId() !== null ? (string) $repair->technicianId() : null,
            status:            $repair->status()->value,
            statusLabel:       $statusLabel,
            notes:             $repair->notes(),
            repairNumber:      $repair->repairNumber(),
            diagnosis:         $repair->diagnosis(),
            actions:           $repair->actions(),
            tests:             $repair->tests(),
            result:            $repair->result()->value,
            cost:              $repair->cost(),
            approvedBy:        $repair->approvedBy() !== null ? (string) $repair->approvedBy() : null,
            createdAt:         $repair->createdAt()->format('Y-m-d H:i:s'),
            startedAt:         $repair->startedAt()?->format('Y-m-d H:i:s'),
            completedAt:       $repair->completedAt()?->format('Y-m-d H:i:s'),
        );
    }
}
