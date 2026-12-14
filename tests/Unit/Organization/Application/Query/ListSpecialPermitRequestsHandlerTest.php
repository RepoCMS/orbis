<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Query;

use App\Organization\Application\Query\ListSpecialPermitRequests\ListSpecialPermitRequestsHandler;
use App\Organization\Application\Query\ListSpecialPermitRequests\ListSpecialPermitRequestsQuery;
use App\Organization\Application\Query\Response\SpecialPermitRequestResponse;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use PHPUnit\Framework\TestCase;

final class ListSpecialPermitRequestsHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    public function testReturnsMappedRequests(): void
    {
        $request = SpecialPermitRequest::request(
            id: new SpecialPermitRequestIdValueObject('01HZ0000000000000000000003'),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            type: SpecialPermitType::MEDICAL,
            startDate: new \DateTimeImmutable('2027-03-01'),
            endDate: new \DateTimeImmutable('2027-03-02'),
            reason: 'Cita médica',
        );

        $repo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $repo->method('findByEmployeeId')->willReturn([$request]);

        $handler = new ListSpecialPermitRequestsHandler($repo);
        $result = ($handler)(new ListSpecialPermitRequestsQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(1, $result);
        self::assertInstanceOf(SpecialPermitRequestResponse::class, $result[0]);
        self::assertSame(self::EMPLOYEE_ID, $result[0]->employeeId);
        self::assertSame(SpecialPermitType::MEDICAL->value, $result[0]->type);
        self::assertSame('Médico', $result[0]->typeLabel);
        self::assertSame(SpecialPermitRequestStatus::PENDING->value, $result[0]->status);
        self::assertSame('2027-03-01', $result[0]->startDate);
        self::assertSame('2027-03-02', $result[0]->endDate);
        self::assertSame(2, $result[0]->days);
        self::assertSame('Cita médica', $result[0]->reason);
    }

    public function testReturnsEmptyWhenNoRequests(): void
    {
        $repo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $repo->method('findByEmployeeId')->willReturn([]);

        $handler = new ListSpecialPermitRequestsHandler($repo);
        $result = ($handler)(new ListSpecialPermitRequestsQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(0, $result);
    }
}
