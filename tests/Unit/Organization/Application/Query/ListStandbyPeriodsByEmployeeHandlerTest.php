<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Query;

use App\Organization\Application\Query\ListStandbyPeriodsByEmployee\ListStandbyPeriodsByEmployeeHandler;
use App\Organization\Application\Query\ListStandbyPeriodsByEmployee\ListStandbyPeriodsByEmployeeQuery;
use App\Organization\Application\Query\Response\StandbyPeriodResponse;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use PHPUnit\Framework\TestCase;

final class ListStandbyPeriodsByEmployeeHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    public function testReturnsMappedPeriods(): void
    {
        $scheduled = StandbyPeriod::schedule(
            id: new StandbyPeriodIdValueObject('01HZ0000000000000000000001'),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            startDate: new \DateTimeImmutable('2027-07-01'),
            endDate: new \DateTimeImmutable('2027-07-03'),
            notes: 'Fin de semana',
        );
        $inProgress = StandbyPeriod::schedule(
            id: new StandbyPeriodIdValueObject('01HZ0000000000000000000002'),
            employeeId: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            startDate: new \DateTimeImmutable('2026-01-10'),
            endDate: new \DateTimeImmutable('2026-01-11'),
        );

        $repo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $repo->method('findByEmployeeId')->willReturn([$scheduled, $inProgress]);

        $handler = new ListStandbyPeriodsByEmployeeHandler($repo);
        $result = ($handler)(new ListStandbyPeriodsByEmployeeQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(2, $result);
        self::assertInstanceOf(StandbyPeriodResponse::class, $result[0]);
        self::assertSame(StandbyPeriodStatus::SCHEDULED->value, $result[0]->status);
        self::assertSame('Programado', $result[0]->statusLabel);
        self::assertTrue($result[0]->isActive);
        self::assertSame('2027-07-01', $result[0]->startedAt);
        self::assertSame('2027-07-03', $result[0]->endedAt);
        self::assertSame(3, $result[0]->days);
        self::assertSame('Fin de semana', $result[0]->notes);
        self::assertSame(StandbyPeriodStatus::IN_PROGRESS->value, $result[1]->status);
    }

    public function testReturnsEmptyWhenNoPeriods(): void
    {
        $repo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $repo->method('findByEmployeeId')->willReturn([]);

        $handler = new ListStandbyPeriodsByEmployeeHandler($repo);
        $result = ($handler)(new ListStandbyPeriodsByEmployeeQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(0, $result);
    }
}
