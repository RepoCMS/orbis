<?php

declare(strict_types=1);

namespace App\Organization\Application\Query\ListVacationRequests;

use App\Organization\Application\Query\Response\VacationRequestListItemResponse;
use App\Organization\Domain\Enums\VacationRequestStatus;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\VacationRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;

final readonly class ListVacationRequestsHandler
{
    public function __construct(
        private VacationRequestRepositoryInterface $vacationRequestRepository,
        private EmployeeRepositoryInterface $employeeRepository,
    ) {
    }

    /** @return VacationRequestListItemResponse[] */
    public function __invoke(ListVacationRequestsQuery $query): array
    {
        $status = $query->status !== null ? VacationRequestStatus::tryFrom($query->status) : null;

        $requests = $this->vacationRequestRepository->findAll(
            status: $status,
            employeeId: $query->employeeId !== null ? new EmployeeIdValueObject($query->employeeId) : null,
            limit: $query->limit,
        );

        $employeeNames = $this->resolveEmployeeNames($requests);

        return array_map(
            static function ($request) use ($employeeNames): VacationRequestListItemResponse {
                $employeeId = (string) $request->employeeId();
                $requestedBy = $request->requestedBy() !== null ? (string) $request->requestedBy() : null;
                $reviewedBy = $request->reviewedBy() !== null ? (string) $request->reviewedBy() : null;

                return new VacationRequestListItemResponse(
                    id:              (string) $request->id(),
                    employeeId:      $employeeId,
                    employeeName:    $employeeNames[$employeeId] ?? null,
                    startDate:       $request->startDate()->format('Y-m-d'),
                    endDate:         $request->endDate()->format('Y-m-d'),
                    status:          $request->status()->value,
                    statusLabel:     $request->status()->label(),
                    requestedBy:     $requestedBy,
                    requestedByName: $requestedBy !== null ? ($employeeNames[$requestedBy] ?? null) : null,
                    reviewedBy:      $reviewedBy,
                    reviewedByName:  $reviewedBy !== null ? ($employeeNames[$reviewedBy] ?? null) : null,
                    rejectionReason: $request->rejectionReason(),
                    createdAt:       $request->createdAt()->format('Y-m-d H:i'),
                );
            },
            $requests,
        );
    }

    /**
     * @param array<int, \App\Organization\Domain\Entities\VacationRequest> $requests
     *
     * @return array<string, string>
     */
    private function resolveEmployeeNames(array $requests): array
    {
        $ids = [];
        foreach ($requests as $request) {
            $ids[(string) $request->employeeId()] = true;
            if ($request->requestedBy() !== null) {
                $ids[(string) $request->requestedBy()] = true;
            }
            if ($request->reviewedBy() !== null) {
                $ids[(string) $request->reviewedBy()] = true;
            }
        }

        $names = [];
        foreach (array_keys($ids) as $id) {
            $employee = $this->employeeRepository->findById(new EmployeeIdValueObject($id));
            if ($employee !== null) {
                $names[$id] = $employee->fullName();
            }
        }

        return $names;
    }
}
