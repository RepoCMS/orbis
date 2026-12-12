<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\RepairPolicy;

final readonly class RepairPolicyResponse
{
    public function __construct(
        public string $id,
        public ?string $productId,
        public ?string $category,
        public int $maxRepairs,
        public ?int $requiresApprovalAfter,
        public bool $active,
    ) {
    }

    public static function fromEntity(RepairPolicy $policy): self
    {
        return new self(
            id:                    (string) $policy->id(),
            productId:             $policy->productId() !== null ? (string) $policy->productId() : null,
            category:              $policy->category(),
            maxRepairs:            $policy->maxRepairs(),
            requiresApprovalAfter: $policy->requiresApprovalAfter(),
            active:                $policy->isActive(),
        );
    }
}
