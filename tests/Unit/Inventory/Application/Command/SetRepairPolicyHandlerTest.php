<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\SetRepairPolicy\SetRepairPolicyCommand;
use App\Inventory\Application\Command\SetRepairPolicy\SetRepairPolicyHandler;
use App\Inventory\Domain\Entities\RepairPolicy;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairPolicyRepositoryInterface;
use App\Inventory\Domain\ValueObjects\RepairPolicyIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class SetRepairPolicyHandlerTest extends TestCase
{
    private const POLICY_ID = '01HZ0000000000000000000600';
    private const ACTOR_ID  = '01HZ0000000000000000000601';

    public function testCreatesCategoryPolicyWithoutExistingPolicy(): void
    {
        $policyRepository = $this->createMock(RepairPolicyRepositoryInterface::class);
        $policyRepository->method('findActiveForProductOrCategory')->willReturn(null);
        $policyRepository->expects(self::once())
            ->method('save')
            ->with(self::isInstanceOf(RepairPolicy::class));

        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->expects(self::never())->method('findById');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::POLICY_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');

        $handler = new SetRepairPolicyHandler(
            $policyRepository,
            $productRepository,
            $idGenerator,
            $transactionManager,
        );

        $id = $handler(new SetRepairPolicyCommand(
            productId: null,
            category: 'dispenser',
            maxRepairs: 4,
            requiresApprovalAfter: 3,
            active: true,
            actorId: self::ACTOR_ID,
        ));

        self::assertSame(self::POLICY_ID, (string) $id);
        self::assertInstanceOf(RepairPolicyIdValueObject::class, $id);
    }
}
