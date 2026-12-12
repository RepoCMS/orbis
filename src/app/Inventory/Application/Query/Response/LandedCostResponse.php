<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\LandedCost;

final readonly class LandedCostResponse
{
    public function __construct(
        public string $id,
        public string $entryId,
        public string $type,
        public string $amount,
        public string $baseAmount,
        public string $currency,
        public string $exchangeRate,
        public string $allocationMethod,
        public ?string $documentReference,
        public bool $recoverableTax,
        public string $status,
        public ?string $allocatedAt,
        public ?string $notes,
        public string $createdAt,
        public string $updatedAt,
    ) {
    }

    public static function fromEntity(LandedCost $landedCost): self
    {
        return new self(
            id:                (string) $landedCost->id(),
            entryId:           (string) $landedCost->entryId(),
            type:              $landedCost->type()->value,
            amount:            $landedCost->amount(),
            baseAmount:        $landedCost->baseAmount(),
            currency:          $landedCost->currency(),
            exchangeRate:      $landedCost->exchangeRate(),
            allocationMethod:  $landedCost->allocationMethod()->value,
            documentReference: $landedCost->documentReference(),
            recoverableTax:    $landedCost->isRecoverableTax(),
            status:            $landedCost->status()->value,
            allocatedAt:       $landedCost->allocatedAt()?->format('Y-m-d H:i:s'),
            notes:             $landedCost->notes(),
            createdAt:         $landedCost->createdAt()->format('Y-m-d H:i:s'),
            updatedAt:         $landedCost->updatedAt()->format('Y-m-d H:i:s'),
        );
    }
}
