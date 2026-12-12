<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateRepairTemplate;

final readonly class UpdateRepairTemplateCommand
{
    /**
     * @param list<array{productId:string,role:string,quantity:int,order?:int,notes?:?string,bomLineId?:?string}>|null $suggestedParts
     */
    public function __construct(
        public string $id,
        public string $actorId,
        public ?string $name = null,
        public ?bool $active = null,
        public ?array $suggestedParts = null,
    ) {
    }
}
