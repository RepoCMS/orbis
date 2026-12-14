<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Domain\Entities;

use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Organization\Domain\ValueObjects\SpecialPermitRequestIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class SpecialPermitRequestTest extends TestCase
{
    private const REQUEST_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FBV';
    private const REVIEWER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FCV';

    private function makeRequest(?string $requestedBy = null): SpecialPermitRequest
    {
        return SpecialPermitRequest::request(
            new SpecialPermitRequestIdValueObject(self::REQUEST_ID),
            new EmployeeIdValueObject(self::EMPLOYEE_ID),
            SpecialPermitType::MEDICAL,
            new DateTimeImmutable('2026-01-10'),
            new DateTimeImmutable('2026-01-10'),
            'Cita médica',
            $requestedBy !== null ? new EmployeeIdValueObject($requestedBy) : null,
        );
    }

    public function testCreatesPendingRequest(): void
    {
        $request = $this->makeRequest();

        self::assertSame(SpecialPermitRequestStatus::PENDING, $request->status());
        self::assertSame(SpecialPermitType::MEDICAL, $request->type());
        self::assertSame('Cita médica', $request->reason());
        self::assertSame(1, $request->days());
    }

    public function testThrowsWhenEndDateIsBeforeStartDate(): void
    {
        $this->expectException(SpecialPermitRequestException::class);

        SpecialPermitRequest::request(
            new SpecialPermitRequestIdValueObject(self::REQUEST_ID),
            new EmployeeIdValueObject(self::EMPLOYEE_ID),
            SpecialPermitType::PERSONAL,
            new DateTimeImmutable('2026-01-10'),
            new DateTimeImmutable('2026-01-09'),
            'Motivo',
        );
    }

    public function testThrowsWhenReasonIsEmpty(): void
    {
        $this->expectException(SpecialPermitRequestException::class);

        SpecialPermitRequest::request(
            new SpecialPermitRequestIdValueObject(self::REQUEST_ID),
            new EmployeeIdValueObject(self::EMPLOYEE_ID),
            SpecialPermitType::OTHER,
            new DateTimeImmutable('2026-01-10'),
            new DateTimeImmutable('2026-01-10'),
            '   ',
        );
    }

    public function testApprovesPendingRequest(): void
    {
        $request = $this->makeRequest();

        $request->approve(new EmployeeIdValueObject(self::REVIEWER_ID));

        self::assertSame(SpecialPermitRequestStatus::APPROVED, $request->status());
        self::assertSame(self::REVIEWER_ID, (string) $request->reviewedBy());
        self::assertNotNull($request->reviewedAt());
    }

    public function testRequesterCannotApproveOwnRequest(): void
    {
        $request = $this->makeRequest(self::EMPLOYEE_ID);

        $this->expectException(SpecialPermitRequestException::class);

        $request->approve(new EmployeeIdValueObject(self::EMPLOYEE_ID));
    }

    public function testRejectsPendingRequestWithReason(): void
    {
        $request = $this->makeRequest();

        $request->reject(new EmployeeIdValueObject(self::REVIEWER_ID), 'Sin cobertura');

        self::assertSame(SpecialPermitRequestStatus::REJECTED, $request->status());
        self::assertSame('Sin cobertura', $request->rejectionReason());
    }

    public function testCannotRejectWithEmptyReason(): void
    {
        $request = $this->makeRequest();

        $this->expectException(SpecialPermitRequestException::class);

        $request->reject(new EmployeeIdValueObject(self::REVIEWER_ID), '  ');
    }

    public function testCancelsPendingRequest(): void
    {
        $request = $this->makeRequest();

        $request->cancel();

        self::assertSame(SpecialPermitRequestStatus::CANCELLED, $request->status());
    }

    public function testCannotApproveAnAlreadyReviewedRequest(): void
    {
        $request = $this->makeRequest();
        $request->approve(new EmployeeIdValueObject(self::REVIEWER_ID));

        $this->expectException(SpecialPermitRequestException::class);

        $request->approve(new EmployeeIdValueObject(self::REVIEWER_ID));
    }

    public function testCannotCancelApprovedRequest(): void
    {
        $request = $this->makeRequest();
        $request->approve(new EmployeeIdValueObject(self::REVIEWER_ID));

        $this->expectException(SpecialPermitRequestException::class);

        $request->cancel();
    }

    public function testOverlapsDetectsIntersection(): void
    {
        $request = $this->makeRequest();

        self::assertTrue($request->overlaps(new DateTimeImmutable('2026-01-10'), new DateTimeImmutable('2026-01-11')));
        self::assertFalse($request->overlaps(new DateTimeImmutable('2026-01-11'), new DateTimeImmutable('2026-01-12')));
    }
}
