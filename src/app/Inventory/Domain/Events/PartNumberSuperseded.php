<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

final class PartNumberSuperseded extends DomainEvent
{
    public function __construct(
        public readonly string $productId,
        public readonly string $partNumberRevisionId,
        public readonly ?string $previousRevisionId,
        public readonly string $partNumber,
        public readonly string $revision,
        public readonly string $source,
    ) {
        parent::__construct();
    }
}
