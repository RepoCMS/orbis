<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListSpecialPermitRequests;

use App\Organization\Application\Query\Response\SpecialPermitRequestResponse;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;

final readonly class ListSpecialPermitRequestsHandler
{
    public function __construct(
        private SpecialPermitRequestRepositoryInterface $specialPermitRequestRepository,
    ) {
    }

    /** @return SpecialPermitRequestResponse[] */
    public function __invoke(ListSpecialPermitRequestsQuery $query): array
    {
        $requests = $this->specialPermitRequestRepository->findByEmployeeId(
            new EmployeeIdValueObject($query->employeeId),
        );

        return array_map(
            static fn ($request) => SpecialPermitRequestResponse::fromEntity($request),
            $requests,
        );
    }
}
