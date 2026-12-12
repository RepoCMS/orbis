<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SetRepairPolicy;

use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\RepairPolicy;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairPolicyRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class SetRepairPolicyHandler
{
    public function __construct(
        private RepairPolicyRepositoryInterface $policyRepository,
        private ProductRepositoryInterface $productRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(SetRepairPolicyCommand $command): RepairPolicyIdValueObject
    {
        $productId = $command->productId !== null ? new ProductIdValueObject($command->productId) : null;

        if ($productId !== null && $this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->productId);
        }

        $existing = $this->policyRepository->findActiveForProductOrCategory($productId, $command->category);
        $id = new RepairPolicyIdValueObject($this->idGenerator->generate());

        $policy = RepairPolicy::set(
            id: $id,
            productId: $productId,
            category: $command->category,
            maxRepairs: $command->maxRepairs,
            requiresApprovalAfter: $command->requiresApprovalAfter,
            active: $command->active,
        );

        $this->transactionManager->begin();

        try {
            if ($existing !== null) {
                $existing->deactivate();
                $this->policyRepository->save($existing);
            }

            $this->policyRepository->save($policy);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $id;
    }
}
