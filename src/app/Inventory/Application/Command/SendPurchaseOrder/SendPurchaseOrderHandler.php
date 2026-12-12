<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\SendPurchaseOrder;

use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;

final readonly class SendPurchaseOrderHandler
{
    public function __construct(
        private PurchaseOrderRepositoryInterface $purchaseOrderRepository,
    ) {
    }

    public function __invoke(SendPurchaseOrderCommand $command): void
    {
        $id = new PurchaseOrderIdValueObject($command->id);
        $purchaseOrder = $this->purchaseOrderRepository->findById($id)
            ?? throw PurchaseOrderNotFoundException::withId($command->id);

        $purchaseOrder->send($command->sentAt);

        $this->purchaseOrderRepository->save($purchaseOrder);
    }
}
