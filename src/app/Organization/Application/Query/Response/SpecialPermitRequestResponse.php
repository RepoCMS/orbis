<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\Response;

use App\Organization\Domain\Entities\SpecialPermitRequest;

final readonly class SpecialPermitRequestResponse
{
    public function __construct(
        public string $id,
        public string $employeeId,
        public string $type,
        public string $typeLabel,
        public string $status,
        public string $statusLabel,
        public string $startDate,
        public string $endDate,
        public int $days,
        public string $reason,
        public ?string $requestedBy,
        public ?string $reviewedBy,
        public ?string $rejectionReason,
        public string $createdAt,
        public ?string $reviewedAt,
        public ?string $updatedAt,
    ) {
    }

    public static function fromEntity(SpecialPermitRequest $request): self
    {
        return new self(
            id: (string) $request->id(),
            employeeId: (string) $request->employeeId(),
            type: $request->type()->value,
            typeLabel: $request->type()->label(),
            status: $request->status()->value,
            statusLabel: $request->status()->label(),
            startDate: $request->startDate()->format('Y-m-d'),
            endDate: $request->endDate()->format('Y-m-d'),
            days: $request->days(),
            reason: $request->reason(),
            requestedBy: $request->requestedBy() !== null ? (string) $request->requestedBy() : null,
            reviewedBy: $request->reviewedBy() !== null ? (string) $request->reviewedBy() : null,
            rejectionReason: $request->rejectionReason(),
            createdAt: $request->createdAt()->format('Y-m-d H:i:s'),
            reviewedAt: $request->reviewedAt()?->format('Y-m-d H:i:s'),
            updatedAt: $request->updatedAt()?->format('Y-m-d H:i:s'),
        );
    }
}
