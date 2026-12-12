<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateRepairTemplate;

final readonly class CreateRepairTemplateCommand
{
    /**
     * @param list<array{productId:string,role:string,quantity:int,order?:int,notes?:?string,bomLineId?:?string}> $suggestedParts
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $actorId,
        public ?string $appliesToProductId = null,
        public ?string $appliesToModelId = null,
        public ?string $moduleType = null,
        public ?string $diagnosisCode = null,
        public array $suggestedParts = [],
    ) {
    }
}
