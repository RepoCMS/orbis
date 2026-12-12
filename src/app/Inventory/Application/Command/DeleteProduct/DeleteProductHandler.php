<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\DeleteProduct;

use App\Inventory\Application\Exception\ProductHasStockException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Repositories\NonserializedStockRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;

final readonly class DeleteProductHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private NonserializedStockRepositoryInterface $nonserializedStockRepository,
    ) {
    }

    public function __invoke(DeleteProductCommand $command): void
    {
        $id = new ProductIdValueObject($command->id);

        $product = $this->productRepository->findById($id)
            ?? throw ProductNotFoundException::withId($command->id);

        $hasStock = !empty($this->serializedStockRepository->findByProduct($id))
            || !empty($this->nonserializedStockRepository->findByProduct($id));

        if ($hasStock) {
            throw ProductHasStockException::cannotDelete();
        }

        $product->delete();

        $this->productRepository->save($product);
    }
}
