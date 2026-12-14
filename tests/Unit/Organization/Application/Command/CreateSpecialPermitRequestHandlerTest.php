<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Organization\Application\Command\CreateSpecialPermitRequest\CreateSpecialPermitRequestCommand;
use App\Organization\Application\Command\CreateSpecialPermitRequest\CreateSpecialPermitRequestHandler;
use App\Organization\Application\Exception\EmployeeNotFoundException;
use App\Organization\Domain\Entities\Employee;
use App\Organization\Domain\Entities\SpecialPermitRequest;
use App\Organization\Domain\Enums\EmployeeProfile;
use App\Organization\Domain\Enums\SpecialPermitRequestStatus;
use App\Organization\Domain\Enums\SpecialPermitType;
use App\Organization\Domain\Events\SpecialPermitRequested;
use App\Organization\Domain\Exceptions\SpecialPermitRequestException;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\SpecialPermitRequestRepositoryInterface;
use App\Organization\Domain\ValueObjects\EmployeeEmailValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdentificationNumberValueObject;
use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class CreateSpecialPermitRequestHandlerTest extends TestCase
{
    private const EMPLOYEE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const GENERATED_REQUEST_ID = '01DXZ6NDEKTSV4RRFFQ69G5ABC';
    private const VALID_ID = '1710034065';

    private function makeEmployee(): Employee
    {
        return Employee::register(
            id: new EmployeeIdValueObject(self::EMPLOYEE_ID),
            identificationNumber: new EmployeeIdentificationNumberValueObject(self::VALID_ID),
            firstName: 'Juan Carlos',
            lastName: 'Pérez García',
            email: new EmployeeEmailValueObject('juan.perez@example.com'),
            phoneNumber: '0998765432',
            hiredAt: new \DateTimeImmutable('2023-01-01'),
            profile: EmployeeProfile::TECHNICIAN,
        );
    }

    public function testCreatesPermitRequestSuccessfully(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $requestRepo = $this->createMock(SpecialPermitRequestRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        $employeeRepo->method('findById')->willReturn($this->makeEmployee());
        $idGenerator->method('generate')->willReturn(self::GENERATED_REQUEST_ID);

        $savedRequest = null;
        $requestRepo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (SpecialPermitRequest $request) use (&$savedRequest): void {
                $savedRequest = $request;
            });

        $publisher->expects($this->once())
            ->method('publish')
            ->with($this->isInstanceOf(SpecialPermitRequested::class));

        $handler = new CreateSpecialPermitRequestHandler(
            $employeeRepo,
            $requestRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );

        $result = ($handler)(new CreateSpecialPermitRequestCommand(
            employeeId: self::EMPLOYEE_ID,
            type: 'medical',
            startDate: '2027-03-01',
            endDate: '2027-03-02',
            reason: 'Cita médica',
        ));

        self::assertSame(self::GENERATED_REQUEST_ID, $result);
        self::assertNotNull($savedRequest);
        self::assertSame(self::EMPLOYEE_ID, (string) $savedRequest->employeeId());
        self::assertSame(SpecialPermitType::MEDICAL, $savedRequest->type());
        self::assertSame(SpecialPermitRequestStatus::PENDING, $savedRequest->status());
        self::assertSame('Cita médica', $savedRequest->reason());
    }

    public function testThrowsWhenEmployeeNotFound(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturn(null);

        $handler = new CreateSpecialPermitRequestHandler(
            $employeeRepo,
            $this->createMock(SpecialPermitRequestRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(EmployeeNotFoundException::class);

        ($handler)(new CreateSpecialPermitRequestCommand(
            employeeId: self::EMPLOYEE_ID,
            type: 'medical',
            startDate: '2027-03-01',
            endDate: '2027-03-02',
            reason: 'Cita médica',
        ));
    }

    public function testThrowsWhenTypeIsInvalid(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $employeeRepo->method('findById')->willReturn($this->makeEmployee());

        $handler = new CreateSpecialPermitRequestHandler(
            $employeeRepo,
            $this->createMock(SpecialPermitRequestRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('Tipo de permiso inválido.');

        ($handler)(new CreateSpecialPermitRequestCommand(
            employeeId: self::EMPLOYEE_ID,
            type: 'vacation',
            startDate: '2027-03-01',
            endDate: '2027-03-02',
            reason: 'Cita médica',
        ));
    }

    public function testThrowsWhenReasonIsEmpty(): void
    {
        $employeeRepo = $this->createMock(EmployeeRepositoryInterface::class);
        $idGenerator = $this->createMock(IdGeneratorInterface::class);

        $employeeRepo->method('findById')->willReturn($this->makeEmployee());
        $idGenerator->method('generate')->willReturn(self::GENERATED_REQUEST_ID);

        $handler = new CreateSpecialPermitRequestHandler(
            $employeeRepo,
            $this->createMock(SpecialPermitRequestRepositoryInterface::class),
            $idGenerator,
            $this->createMock(TransactionManagerInterface::class),
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(SpecialPermitRequestException::class);
        $this->expectExceptionMessage('El motivo del permiso no puede estar vacío.');

        ($handler)(new CreateSpecialPermitRequestCommand(
            employeeId: self::EMPLOYEE_ID,
            type: 'personal',
            startDate: '2027-03-01',
            endDate: '2027-03-02',
            reason: '   ',
        ));
    }
}
