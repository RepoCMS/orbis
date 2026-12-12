<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SetRepairPolicy;

final readonly class SetRepairPolicyCommand
{
    public function __construct(
        public ?string $productId,
        public ?string $category,
        public int $maxRepairs,
        public ?int $requiresApprovalAfter,
        public bool $active,
        public string $actorId,
    ) {
    }
}
