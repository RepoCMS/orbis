<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListRepairPolicies;

use App\Inventory\Application\Query\Response\RepairPolicyListResponse;
use App\Inventory\Application\Query\Response\RepairPolicyResponse;
use App\Inventory\Domain\Repositories\RepairPolicyRepositoryInterface;

final readonly class ListRepairPoliciesHandler
{
    public function __construct(
        private RepairPolicyRepositoryInterface $policyRepository,
    ) {
    }

    public function __invoke(ListRepairPoliciesQuery $query): RepairPolicyListResponse
    {
        $policies = array_filter(
            $this->policyRepository->findActive(),
            static function ($policy) use ($query): bool {
                if ($query->productId !== null && (string) $policy->productId() !== $query->productId) {
                    return false;
                }

                return $query->category === null || $policy->category() === $query->category;
            },
        );

        return new RepairPolicyListResponse(
            policies: array_values(array_map(
                fn ($policy) => RepairPolicyResponse::fromEntity($policy),
                $policies,
            )),
        );
    }
}
