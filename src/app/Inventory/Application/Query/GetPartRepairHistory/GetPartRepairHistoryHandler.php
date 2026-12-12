<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartRepairHistory;

use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\PartRepairResponse;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

final readonly class GetPartRepairHistoryHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private RepairRepositoryInterface $repairRepository,
    ) {
    }

    /** @return list<PartRepairResponse> */
    public function __invoke(GetPartRepairHistoryQuery $query): array
    {
        $partId = new PartInstanceIdValueObject($query->partInstanceId);
        if ($this->partInstanceRepository->findById($partId) === null) {
            throw PartInstanceNotFoundException::withId($query->partInstanceId);
        }

        return array_map(
            static fn ($repair) => PartRepairResponse::fromEntity($repair),
            $this->repairRepository->findByPartInstance($partId),
        );
    }
}
