<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain\Entities;

use App\Organization\Domain\Entities\VacationPeriod;
use App\Organization\Domain\Enums\VacationPeriodStatus;
use App\Organization\Domain\Exceptions\VacationPeriodException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\VacationPeriodIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class VacationPeriodTest extends TestCase
{
    private const PERIOD_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FBV';

    private function makePeriod(string $start = '+10 days', string $end = '+15 days'): VacationPeriod
    {
        return VacationPeriod::schedule(
            new VacationPeriodIdValueObject(self::PERIOD_ID),
            new EmployeeIdValueObject(self::EMPLOYEE_ID),
            new DateTimeImmutable($start),
            new DateTimeImmutable($end),
        );
    }

    public function testSchedulesFuturePeriod(): void
    {
        $period = $this->makePeriod();

        self::assertSame(VacationPeriodStatus::SCHEDULED, $period->status());
        self::assertSame(self::PERIOD_ID, (string) $period->id());
        self::assertSame(self::EMPLOYEE_ID, (string) $period->employeeId());
    }

    public function testStartsInProgressWhenStartDateIsTodayOrPast(): void
    {
        self::assertSame(VacationPeriodStatus::IN_PROGRESS, $this->makePeriod('today')->status());
        self::assertSame(VacationPeriodStatus::IN_PROGRESS, $this->makePeriod('-2 days', '+2 days')->status());
    }

    public function testThrowsWhenEndDateIsBeforeStartDate(): void
    {
        $this->expectException(VacationPeriodException::class);

        $this->makePeriod('+5 days', '+1 days');
    }

    public function testBeginsScheduledPeriod(): void
    {
        $period = $this->makePeriod();

        $period->begin();

        self::assertSame(VacationPeriodStatus::IN_PROGRESS, $period->status());
    }

    public function testCannotBeginAnInProgressPeriod(): void
    {
        $period = $this->makePeriod('today');

        $this->expectException(VacationPeriodException::class);

        $period->begin();
    }

    public function testCompletesInProgressPeriod(): void
    {
        $period = $this->makePeriod('today');

        $period->complete();

        self::assertSame(VacationPeriodStatus::COMPLETED, $period->status());
    }

    public function testCompletesWithActualEndDate(): void
    {
        $period = $this->makePeriod('today');

        $period->complete(new DateTimeImmutable('today'));

        self::assertSame(VacationPeriodStatus::COMPLETED, $period->status());
    }

    public function testCannotCompleteScheduledPeriod(): void
    {
        $period = $this->makePeriod();

        $this->expectException(VacationPeriodException::class);

        $period->complete();
    }

    public function testCancelsActivePeriod(): void
    {
        $period = $this->makePeriod();

        $period->cancel();

        self::assertSame(VacationPeriodStatus::CANCELLED, $period->status());
    }

    public function testCannotCancelCompletedPeriod(): void
    {
        $period = $this->makePeriod('today');
        $period->complete();

        $this->expectException(VacationPeriodException::class);

        $period->cancel();
    }

    public function testOverlapsDetectsIntersection(): void
    {
        $period = $this->makePeriod('2026-01-10', '2026-01-20');

        self::assertTrue($period->overlaps(new DateTimeImmutable('2026-01-15'), new DateTimeImmutable('2026-01-25')));
        self::assertTrue($period->overlaps(new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-01-12')));
        self::assertFalse($period->overlaps(new DateTimeImmutable('2026-01-21'), new DateTimeImmutable('2026-01-25')));
    }

    public function testDaysCountsInclusiveRange(): void
    {
        self::assertSame(6, $this->makePeriod('2026-01-10', '2026-01-15')->days());
        self::assertSame(1, $this->makePeriod('2026-01-10', '2026-01-10')->days());
    }
}
