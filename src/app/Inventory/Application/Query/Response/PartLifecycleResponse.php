<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\Response;

final readonly class PartLifecycleResponse
{
    /**
     * @param list<PartNumberRevisionResponse> $revisions
     * @param list<PartInstallationResponse>   $installations
     * @param list<PartReturnResponse>         $returns
     * @param list<PartLifecycleEventResponse> $events
     * @param list<RepairResponse>             $repairs
     * @param list<TransformationResponse>     $transformations
     */
    public function __construct(
        public PartInstanceResponse $part,
        public int $fieldDays,
        public array $revisions,
        public array $installations,
        public array $returns,
        public array $events,
        public array $repairs,
        public array $transformations,
    ) {
    }
}
