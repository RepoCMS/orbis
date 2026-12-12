<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartLifecycle;

use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\PartCommercialResponse;
use App\Inventory\Application\Query\Response\PartInstallationResponse;
use App\Inventory\Application\Query\Response\PartInstanceResponse;
use App\Inventory\Application\Query\Response\PartLifecycleEventResponse;
use App\Inventory\Application\Query\Response\PartLifecycleResponse;
use App\Inventory\Application\Query\Response\PartNumberRevisionResponse;
use App\Inventory\Application\Query\Response\PartReturnResponse;
use App\Inventory\Application\Query\Response\RepairResponse;
use App\Inventory\Application\Query\Response\TransformationResponse;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\PartReturnRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\TransformationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;

final readonly class GetPartLifecycleHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private PartInstallationRepositoryInterface $installationRepository,
        private PartReturnRepositoryInterface $returnRepository,
        private PartLifecycleEventRepositoryInterface $eventRepository,
        private RepairRepositoryInterface $repairRepository,
        private TransformationRepositoryInterface $transformationRepository,
        private ProductRepositoryInterface $productRepository,
    ) {
    }

    public function __invoke(GetPartLifecycleQuery $query): PartLifecycleResponse|PartCommercialResponse
    {
        $partId = new PartInstanceIdValueObject($query->partInstanceId);
        $part = $this->partInstanceRepository->findById($partId)
            ?? throw PartInstanceNotFoundException::withId($query->partInstanceId);

        if ($query->commercialOnly) {
            return PartCommercialResponse::fromEntity(
                $part,
                $this->productRepository->findById(new ProductIdValueObject((string) $part->productId())),
            );
        }

        $installations = $this->installationRepository->findByPartInstance($partId);

        return new PartLifecycleResponse(
            part: PartInstanceResponse::fromEntity($part),
            fieldDays: self::fieldDays($installations),
            revisions: array_map(
                fn ($revision) => PartNumberRevisionResponse::fromEntity($revision),
                $this->revisionRepository->findByProduct($part->productId()),
            ),
            installations: array_map(
                fn ($installation) => PartInstallationResponse::fromEntity($installation),
                $installations,
            ),
            returns: array_map(
                fn ($return) => PartReturnResponse::fromEntity($return),
                $this->returnRepository->findByPartInstance($partId),
            ),
            events: array_map(
                fn ($event) => PartLifecycleEventResponse::fromEntity($event),
                $this->eventRepository->findByPartInstance($partId),
            ),
            repairs: array_map(
                fn ($repair) => RepairResponse::fromEntity($repair),
                $this->repairRepository->findByPartInstance($partId),
            ),
            transformations: array_map(
                fn ($transformation) => TransformationResponse::fromEntity($transformation),
                $this->transformationRepository->findByPartInstance($partId),
            ),
        );
    }

    /** @param list<PartInstallation> $installations */
    private static function fieldDays(array $installations): int
    {
        $now = new DateTimeImmutable();
        $days = 0;

        foreach ($installations as $installation) {
            $end = $installation->removedAt() ?? $now;
            if ($end <= $installation->installedAt()) {
                continue;
            }

            $days += (int) $installation->installedAt()->diff($end)->days;
        }

        return $days;
    }
}
