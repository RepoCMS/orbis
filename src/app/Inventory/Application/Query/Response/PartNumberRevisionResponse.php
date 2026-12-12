<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

use App\Inventory\Domain\Entities\PartNumberRevision;

final readonly class PartNumberRevisionResponse
{
    public function __construct(
        public string $id,
        public string $productId,
        public string $partNumber,
        public string $revision,
        public string $source,
        public ?string $sourceVersion,
        public string $effectiveFrom,
        public ?string $effectiveTo,
        public ?string $supersedesId,
        public string $status,
        public ?string $notes,
        public string $createdAt,
    ) {
    }

    public static function fromEntity(PartNumberRevision $revision): self
    {
        return new self(
            id:             (string) $revision->id(),
            productId:      (string) $revision->productId(),
            partNumber:     $revision->partNumber(),
            revision:       $revision->revision(),
            source:         $revision->source()->value,
            sourceVersion:  $revision->sourceVersion(),
            effectiveFrom:  $revision->effectiveFrom()->format('Y-m-d'),
            effectiveTo:    $revision->effectiveTo()?->format('Y-m-d'),
            supersedesId:   $revision->supersedesId() !== null ? (string) $revision->supersedesId() : null,
            status:         $revision->status()->value,
            notes:          $revision->notes(),
            createdAt:      $revision->createdAt()->format('Y-m-d H:i:s'),
        );
    }
}
