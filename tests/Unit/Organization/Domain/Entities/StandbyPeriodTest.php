<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain\Entities;

use App\Organization\Domain\Entities\StandbyPeriod;
use App\Organization\Domain\Enums\StandbyPeriodStatus;
use App\Organization\Domain\Exceptions\StandbyPeriodException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\StandbyPeriodIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class StandbyPeriodTest extends TestCase
{
    private const PERIOD_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FBV';

    private function makePeriod(string $start = '+10 days', string $end = '+11 days'): StandbyPeriod
    {
        return StandbyPeriod::schedule(
            new StandbyPeriodIdValueObject(self::PERIOD_ID),
            new EmployeeIdValueObject(self::EMPLOYEE_ID),
            new DateTimeImmutable($start),
            new DateTimeImmutable($end),
            'Cobertura fin de semana',
        );
    }

    public function testSchedulesFuturePeriod(): void
    {
        $period = $this->makePeriod();

        self::assertSame(StandbyPeriodStatus::SCHEDULED, $period->status());
        self::assertSame('Cobertura fin de semana', $period->notes());
        self::assertSame(self::PERIOD_ID, (string) $period->id());
    }

    public function testStartsInProgressWhenStartDateIsTodayOrPast(): void
    {
        self::assertSame(StandbyPeriodStatus::IN_PROGRESS, $this->makePeriod('today', 'today')->status());
    }

    public function testThrowsWhenEndDateIsBeforeStartDate(): void
    {
        $this->expectException(StandbyPeriodException::class);

        $this->makePeriod('+5 days', '+1 days');
    }

    public function testBeginsAndCompletes(): void
    {
        $period = $this->makePeriod();

        $period->begin();
        self::assertSame(StandbyPeriodStatus::IN_PROGRESS, $period->status());

        $period->complete();
        self::assertSame(StandbyPeriodStatus::COMPLETED, $period->status());
    }

    public function testCannotBeginAnInProgressPeriod(): void
    {
        $period = $this->makePeriod('today', 'today');

        $this->expectException(StandbyPeriodException::class);

        $period->begin();
    }

    public function testCannotCompleteScheduledPeriod(): void
    {
        $period = $this->makePeriod();

        $this->expectException(StandbyPeriodException::class);

        $period->complete();
    }

    public function testCancelsActivePeriod(): void
    {
        $period = $this->makePeriod();

        $period->cancel();

        self::assertSame(StandbyPeriodStatus::CANCELLED, $period->status());
    }

    public function testCannotCancelCompletedPeriod(): void
    {
        $period = $this->makePeriod('today', 'today');
        $period->complete();

        $this->expectException(StandbyPeriodException::class);

        $period->cancel();
    }

    public function testOverlapsDetectsIntersection(): void
    {
        $period = $this->makePeriod('2026-01-10', '2026-01-11');

        self::assertTrue($period->overlaps(new DateTimeImmutable('2026-01-11'), new DateTimeImmutable('2026-01-12')));
        self::assertFalse($period->overlaps(new DateTimeImmutable('2026-01-12'), new DateTimeImmutable('2026-01-13')));
    }

    public function testDaysCountsInclusiveRange(): void
    {
        self::assertSame(2, $this->makePeriod('2026-01-10', '2026-01-11')->days());
    }
}
