<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\BackfillPartInstances;

use App\Inventory\Application\Service\PartInstanceProvisioner;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\SerializedStockIdValueObject;
use App\Shared\Application\Import\ImportResult;
use App\Shared\Application\Service\TransactionManagerInterface;

final readonly class BackfillPartInstancesHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
        private PartInstanceProvisioner $provisioner,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(BackfillPartInstancesCommand $command): ImportResult
    {
        $imported = 0;
        $errors = 0;
        $errorDetail = [];

        foreach ($this->productRepository->findAll() as $product) {
            try {
                if (!$command->dryRun) {
                    $this->provisioner->ensureLegacyRevision($product->id());
                }
            } catch (\Throwable $e) {
                ++$errors;
                $errorDetail[] = sprintf('Product %s: %s', (string) $product->id(), $e->getMessage());
            }
        }

        $afterId = $command->fromSerializedStockId !== null
            ? new SerializedStockIdValueObject($command->fromSerializedStockId)
            : null;

        $stocks = $this->serializedStockRepository->findWithoutPartInstance(
            max(1, $command->limit),
            $afterId,
        );

        foreach ($stocks as $stock) {
            if ($command->dryRun) {
                ++$imported;
                continue;
            }

            $this->transactionManager->begin();

            try {
                $this->provisioner->provisionFromSerializedStock($stock);
                $this->transactionManager->commit();
                ++$imported;
            } catch (\Throwable $e) {
                $this->transactionManager->rollback();
                ++$errors;
                $errorDetail[] = sprintf('Stock %s: %s', (string) $stock->id(), $e->getMessage());
            }
        }

        return new ImportResult(
            imported: $imported,
            errors: $errors,
            skipped: 0,
            errorDetail: $errorDetail,
        );
    }
}
