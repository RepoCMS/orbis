<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartCostLayer;

final readonly class RegisterPartCostLayerCommand
{
    /**
     * @param string[] $evidenceIds
     */
    public function __construct(
        public string $productId,
        public ?string $entryId,
        public ?string $entryItemId,
        public ?string $partInstanceId,
        public int $quantity,
        public string $unitCost,
        public string $currency,
        public string $exchangeRate,
        public \DateTimeImmutable $receivedAt,
        public string $source,
        public array $evidenceIds,
    ) {
    }
}
