<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetRepairLimitStatus;

use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\RepairLimitStatusResponse;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairPolicyRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

final readonly class GetRepairLimitStatusHandler
{
    private const DEFAULT_MAX_REPAIRS = 5;

    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private ProductRepositoryInterface $productRepository,
        private RepairPolicyRepositoryInterface $policyRepository,
    ) {
    }

    public function __invoke(GetRepairLimitStatusQuery $query): RepairLimitStatusResponse
    {
        $partId = new PartInstanceIdValueObject($query->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($query->partInstanceId);

        $product = $this->productRepository->findById($part->productId());
        $policy = $this->policyRepository->findActiveForProductOrCategory(
            $part->productId(),
            $product?->category(),
        );

        $maxRepairs = $policy?->maxRepairs() ?? self::DEFAULT_MAX_REPAIRS;
        $requiresApprovalAfter = $policy?->requiresApprovalAfter();
        $repairCount = $part->reconditionCount();
        $overrideGranted = $part->overrideGrantedBy() !== null;

        return new RepairLimitStatusResponse(
            partInstanceId: $query->partInstanceId,
            maxRepairs: $maxRepairs,
            repairCount: $repairCount,
            requiresApprovalAfter: $requiresApprovalAfter,
            requiresApproval: $requiresApprovalAfter !== null && $repairCount >= $requiresApprovalAfter,
            overrideGranted: $overrideGranted,
            canRepair: $repairCount < $maxRepairs || $overrideGranted,
        );
    }
}
