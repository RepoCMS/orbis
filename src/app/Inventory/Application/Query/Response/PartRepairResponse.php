<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\Repair;

final readonly class PartRepairResponse
{
    public function __construct(
        public string $id,
        public ?string $serializedStockId,
        public ?string $partInstanceId,
        public string $laboratoryId,
        public string $status,
        public ?string $technicianId,
        public ?string $diagnosis,
        public ?string $actions,
        public ?string $tests,
        public string $result,
        public ?string $cost,
        public ?string $approvedBy,
        public ?string $startedAt,
        public ?string $completedAt,
        public string $createdAt,
    ) {
    }

    public static function fromEntity(Repair $repair): self
    {
        return new self(
            id:               (string) $repair->id(),
            serializedStockId: $repair->serializedStockId() !== null ? (string) $repair->serializedStockId() : null,
            partInstanceId:   $repair->partInstanceId() !== null ? (string) $repair->partInstanceId() : null,
            laboratoryId:     (string) $repair->laboratoryId(),
            status:           $repair->status()->value,
            technicianId:     $repair->technicianId() !== null ? (string) $repair->technicianId() : null,
            diagnosis:        $repair->diagnosis(),
            actions:          $repair->actions(),
            tests:            $repair->tests(),
            result:           $repair->result()->value,
            cost:             $repair->cost(),
            approvedBy:       $repair->approvedBy() !== null ? (string) $repair->approvedBy() : null,
            startedAt:        $repair->startedAt()?->format('Y-m-d H:i:s'),
            completedAt:      $repair->completedAt()?->format('Y-m-d H:i:s'),
            createdAt:        $repair->createdAt()->format('Y-m-d H:i:s'),
        );
    }
}
