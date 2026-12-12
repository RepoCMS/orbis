<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\EventSubscriber;

use App\Inventory\Domain\Events\PartNumberSuperseded;
use App\Inventory\Domain\Exceptions\ProductIdException;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class PartCatalogProjectionSubscriber implements EventSubscriberInterface
{
    public function __construct(private ProductRepositoryInterface $productRepository)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PartNumberSuperseded::class => 'onPartNumberSuperseded',
        ];
    }

    public function onPartNumberSuperseded(PartNumberSuperseded $event): void
    {
        $product = $this->productRepository->findById(new ProductIdValueObject($event->productId));

        if ($product === null) {
            return;
        }

        try {
            $product->changeProductCode(new ProductCodeAssignedBySupplierValueObject($event->partNumber));
        } catch (ProductIdException) {
            return;
        }

        $this->productRepository->save($product);
    }
}
