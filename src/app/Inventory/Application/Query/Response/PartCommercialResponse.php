<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\Product;

/**
 * Commercial projection of a part. It intentionally excludes internal
 * diagnostics, costs, evidence and repair history (BR-13).
 */
final readonly class PartCommercialResponse
{
    public function __construct(
        public string $partInstanceId,
        public string $sku,
        public string $description,
        public ?string $warranty,
        public string $conditionCommercial,
    ) {
    }

    public static function fromEntity(PartInstance $part, ?Product $product): self
    {
        return new self(
            partInstanceId:      (string) $part->id(),
            sku:                 $product !== null ? (string) $product->productCode() : (string) $part->productId(),
            description:         $product !== null ? $product->description() : '',
            warranty:            null,
            conditionCommercial: $part->conditionCommercial()->value,
        );
    }
}
