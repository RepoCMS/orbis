<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreatePurchaseOrderWithItems;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderReferenceAlreadyExistsException;
use App\Inventory\Application\Exception\SupplierNotFoundException;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Events\PurchaseOrderCreated;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderItemRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use App\Shared\Application\IdempotentHandlerTrait;
use App\Shared\Application\Service\IdempotencyService;
use App\Shared\Application\Service\IdempotencyServiceInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Shared\Infrastructure\DbExceptionHandlerTrait;

final readonly class CreatePurchaseOrderWithItemsHandler
{
    use DbExceptionHandlerTrait;
    use IdempotentHandlerTrait;

    public function __construct(
        private PurchaseOrderRepositoryInterface $purchaseOrderRepository,
        private PurchaseOrderItemRepositoryInterface $purchaseOrderItemRepository,
        private ProductRepositoryInterface $productRepository,
        private SupplierRepositoryInterface $supplierRepository,
        private DomainEventPublisherInterface $eventPublisher,
        private IdGeneratorInterface $idGenerator,
        private IdempotencyServiceInterface $idempotencyService,
    ) {
    }

    public function __invoke(CreatePurchaseOrderWithItemsCommand $command): PurchaseOrder
    {
        $this->ensureUnique(
            IdempotencyService::buildKey(CreatePurchaseOrderWithItemsCommand::class, serialize($command)),
            CreatePurchaseOrderWithItemsCommand::class,
            $command->createdBy,
        );

        $existing = $this->purchaseOrderRepository->findByReference($command->reference);
        if ($existing !== null) {
            throw PurchaseOrderReferenceAlreadyExistsException::withReference($command->reference);
        }

        $supplierId = new SupplierIdValueObject($command->supplierId);
        $this->supplierRepository->findById($supplierId)
            ?? throw SupplierNotFoundException::withId($command->supplierId);

        foreach ($command->items as $itemData) {
            $productId = new ProductIdValueObject($itemData['productId']);
            $product = $this->productRepository->findById($productId);
            if ($product === null) {
                throw ProductNotFoundException::withId($itemData['productId']);
            }
        }

        $purchaseOrder = null;

        $this->wrapDbExceptions(function () use ($command, $supplierId, &$purchaseOrder): void {
            $poId = new PurchaseOrderIdValueObject($this->idGenerator->generate());
            $purchaseOrder = PurchaseOrder::createDraft(
                id: $poId,
                supplierId: $supplierId,
                reference: $command->reference,
                notes: $command->notes,
                createdBy: new UserIdValueObject($command->createdBy),
                currency: $command->currency,
                exchangeRate: $command->exchangeRate,
                externalReference: $command->externalReference,
                incoterm: $command->incoterm,
                expectedAt: $command->expectedAt,
            );

            $this->purchaseOrderRepository->save($purchaseOrder);

            foreach ($command->items as $itemData) {
                $productId = new ProductIdValueObject($itemData['productId']);

                $partNumberRevisionId = null;
                if (isset($itemData['partNumberRevisionId']) && trim((string) $itemData['partNumberRevisionId']) !== '') {
                    $partNumberRevisionId = new PartNumberRevisionIdValueObject(
                        trim((string) $itemData['partNumberRevisionId']),
                    );
                }

                $item = PurchaseOrderItem::create(
                    id: new PurchaseOrderItemIdValueObject($this->idGenerator->generate()),
                    purchaseOrderId: $poId,
                    productId: $productId,
                    quantityOrdered: $itemData['quantityOrdered'],
                    partNumberRevisionId: $partNumberRevisionId,
                    description: $itemData['description'] ?? null,
                    unitPrice: $itemData['unitPrice'] ?? null,
                    discount: $itemData['discount'] ?? null,
                    taxRate: $itemData['taxRate'] ?? null,
                    expectedAt: $itemData['expectedAt'] ?? null,
                    notes: $itemData['notes'] ?? null,
                );

                $this->purchaseOrderItemRepository->save($item);
            }

            $this->eventPublisher->publish(new PurchaseOrderCreated(
                purchaseOrderId: (string) $poId,
            ));
        });

        assert($purchaseOrder instanceof PurchaseOrder);

        return $purchaseOrder;
    }
}
