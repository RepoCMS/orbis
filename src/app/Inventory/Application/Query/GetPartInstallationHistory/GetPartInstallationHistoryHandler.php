<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartInstallationHistory;

use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\PartInstallationHistoryResponse;
use App\Inventory\Application\Query\Response\PartInstallationResponse;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;

final readonly class GetPartInstallationHistoryHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartInstallationRepositoryInterface $installationRepository,
    ) {
    }

    public function __invoke(GetPartInstallationHistoryQuery $query): PartInstallationHistoryResponse
    {
        $partId = new PartInstanceIdValueObject($query->partInstanceId);
        if ($this->partInstanceRepository->findById($partId) === null) {
            throw PartInstanceNotFoundException::withId($query->partInstanceId);
        }

        return new PartInstallationHistoryResponse(
            partInstanceId: $query->partInstanceId,
            installations: array_map(
                fn ($installation) => PartInstallationResponse::fromEntity($installation),
                $this->installationRepository->findByPartInstance($partId),
            ),
        );
    }
}
