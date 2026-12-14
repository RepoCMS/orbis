<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Query;

use App\Organization\Application\Query\ListEmployeeSpecialPeriods\ListEmployeeSpecialPeriodsHandler;
use App\Organization\Application\Query\ListEmployeeSpecialPeriods\ListEmployeeSpecialPeriodsQuery;
use App\Organization\Application\Query\Response\SpecialPeriodResponse;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\Repositories\StandbyPeriodRepositoryInterface;
use App\Organization\Domain\Repositories\VacationPeriodRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use PHPUnit\Framework\TestCase;

final class ListEmployeeSpecialPeriodsHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    public function testReturnsPeriodsForEmployee(): void
    {
        $employeeId = new EmployeeIdValueObject(self::EMPLOYEE_ID);

        $vacation = VacationPeriod::schedule(
            id: new VacationPeriodIdValueObject('01HZ0000000000000000000001'),
            employeeId: $employeeId,
            startDate: new \DateTimeImmutable('2027-07-01'),
            endDate: new \DateTimeImmutable('2027-07-15'),
        );
        $standby = StandbyPeriod::schedule(
            id: new StandbyPeriodIdValueObject('01HZ0000000000000000000002'),
            employeeId: $employeeId,
            startDate: new \DateTimeImmutable('2027-08-01'),
            endDate: new \DateTimeImmutable('2027-08-02'),
        );
        $permit = SpecialPermitRequest::request(
            id: new SpecialPermitRequestIdValueObject('01HZ0000000000000000000003'),
            employeeId: $employeeId,
            type: SpecialPermitType::MEDICAL,
            startDate: new \DateTimeImmutable('2027-09-01'),
            endDate: new \DateTimeImmutable('2027-09-01'),
            reason: 'Cita médica',
        );

        $vacationRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $vacationRepo->method('findByEmployeeId')->willReturn([$vacation]);

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findByEmployeeId')->willReturn([$standby]);

        $permitRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $permitRepo->method('findByEmployeeId')->willReturn([$permit]);

        $handler = new ListEmployeeSpecialPeriodsHandler($vacationRepo, $standbyRepo, $permitRepo);
        $result = ($handler)(new ListEmployeeSpecialPeriodsQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(3, $result);
        self::assertContainsOnlyInstancesOf(SpecialPeriodResponse::class, $result);
        self::assertSame(['permit', 'standby', 'vacation'], array_map(
            static fn (SpecialPeriodResponse $period): string => $period->type,
            $result,
        ));
    }

    public function testReturnsEmptyWhenNoPeriods(): void
    {
        $vacationRepo = $this->createMock(VacationPeriodRepositoryInterface::class);
        $vacationRepo->method('findByEmployeeId')->willReturn([]);

        $standbyRepo = $this->createMock(StandbyPeriodRepositoryInterface::class);
        $standbyRepo->method('findByEmployeeId')->willReturn([]);

        $permitRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $permitRepo->method('findByEmployeeId')->willReturn([]);

        $handler = new ListEmployeeSpecialPeriodsHandler($vacationRepo, $standbyRepo, $permitRepo);
        $result = ($handler)(new ListEmployeeSpecialPeriodsQuery(
            employeeId: self::EMPLOYEE_ID,
        ));

        self::assertCount(0, $result);
    }
}
