<?php

declare(strict_types=1);

namespace App\Tests\Unit\Organization\Application\Command;

use App\Identity\Application\Command\RegisterUser\RegisterUserHandler;
use App\Identity\Domain\Entities\Role;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\Service\PasswordHasherInterface;
use App\Identity\Domain\ValueObjects\HashedPasswordValueObject;
use App\Identity\Domain\ValueObjects\RoleIdValueObject;
use App\Identity\Domain\ValueObjects\RoleNameValueObject;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Organization\Application\Command\CreateEmployee\CreateEmployeeHandler;
use App\Organization\Application\Command\ImportEmployees\ImportEmployeesCommand;
use App\Organization\Application\Command\ImportEmployees\ImportEmployeesHandler;
use App\Organization\Domain\Repositories\EmployeeRepositoryInterface;
use App\Organization\Domain\Repositories\EmploymentPeriodRepositoryInterface;
use App\Organization\Infrastructure\Import\EmployeeCsvFileParser;
use App\Organization\Infrastructure\Import\EmployeeRowValidator;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Shared\Infrastructure\Import\CsvFileParser;
use PHPUnit\Framework\TestCase;

final class ImportEmployeesHandlerTest extends TestCase
{
    private const ROLE_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5CAV';

    private function createTempCsv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'import_test_');
        $fp = fopen($path, 'w');
        if (!empty($rows)) {
            fputcsv($fp, array_keys($rows[0]), escape: '\\');
            foreach ($rows as $row) {
                fputcsv($fp, array_values($row), escape: '\\');
            }
        }
        fclose($fp);

        return $path;
    }

    private function createRoleRepository(): RoleRepositoryInterface
    {
        $roleRepo = $this->createMock(RoleRepositoryInterface::class);
        $roleRepo->method('findBySlug')->willReturn(Role::create(
            new RoleIdValueObject(self::ROLE_ID),
            new RoleNameValueObject('Técnico'),
            new RoleSlugValueObject('technician'),
        ));

        return $roleRepo;
    }

    private function createRegisterUserHandler(): RegisterUserHandler
    {
        $userRepo = $this->createMock(UserRepositoryInterface::class);
        $userRepo->method('findByUsername')->willReturn(null);

        $roleRepo = $this->createMock(RoleRepositoryInterface::class);
        $roleRepo->method('findById')->willReturn(Role::create(
            new RoleIdValueObject(self::ROLE_ID),
            new RoleNameValueObject('Técnico'),
            new RoleSlugValueObject('technician'),
        ));

        $hasher = $this->createMock(PasswordHasherInterface::class);
        $hasher->method('hash')->willReturn(new HashedPasswordValueObject('$2y$10$hashedpassword'));

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::USER_ID);

        $publisher = $this->createMock(DomainEventPublisherInterface::class);

        return new RegisterUserHandler($userRepo, $roleRepo, $hasher, $idGenerator, $publisher);
    }

    private function createRealCreateHandler(): CreateEmployeeHandler
    {
        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(
            '01JARZ3NDEKTSV4RRFFQ69G5FX',
            '01PR0PR0PR0PR0PR0PR0PR0PR0',
        );

        return new CreateEmployeeHandler(
            $this->createMock(EmployeeRepositoryInterface::class),
            $this->createMock(EmploymentPeriodRepositoryInterface::class),
            $this->createRegisterUserHandler(),
            $this->createMock(TransactionManagerInterface::class),
            $idGenerator,
            $this->createMock(DomainEventPublisherInterface::class),
        );
    }

    private function createHandler(): ImportEmployeesHandler
    {
        return new ImportEmployeesHandler(
            new EmployeeCsvFileParser(new CsvFileParser()),
            new EmployeeRowValidator(),
            $this->createRoleRepository(),
            $this->createRealCreateHandler(),
        );
    }

    private function validRow(): array
    {
        return [
            'identificacion' => '1710034065',
            'nombres' => 'Juan Carlos',
            'apellidos' => 'Perez Garcia',
            'email' => 'juan@example.com',
            'telefono' => '0998765432',
            'fecha_ingreso' => '2024-01-15',
            'perfil' => 'administrative',
            'usuario' => 'juan.perez',
            'rol' => 'technician',
            'password' => 'ChangeMe1!',
        ];
    }

    public function testImportsSuccessfully(): void
    {
        $path = $this->createTempCsv([$this->validRow()]);

        $handler = $this->createHandler();
        $result = ($handler)(new ImportEmployeesCommand(filePath: $path));

        unlink($path);

        self::assertSame(1, $result->imported, 'Errors: ' . implode('; ', $result->errorDetail));
        self::assertSame(0, $result->errors, 'Errors: ' . implode('; ', $result->errorDetail));
        self::assertSame(0, $result->skipped, 'Errors: ' . implode('; ', $result->errorDetail));
    }

    public function testDryRunDoesNotCreateEmployees(): void
    {
        $path = $this->createTempCsv([$this->validRow()]);

        $handler = $this->createHandler();
        $result = ($handler)(new ImportEmployeesCommand(filePath: $path, dryRun: true));

        unlink($path);

        self::assertSame(1, $result->imported, 'Errors: ' . implode('; ', $result->errorDetail));
        self::assertSame(0, $result->errors, 'Errors: ' . implode('; ', $result->errorDetail));
    }

    public function testReturnsErrorForEmptyFile(): void
    {
        $path = $this->createTempCsv([]);

        $handler = $this->createHandler();

        $result = ($handler)(new ImportEmployeesCommand(filePath: $path));

        unlink($path);

        self::assertSame(0, $result->imported);
        self::assertSame(0, $result->errors);
        self::assertSame(0, $result->skipped);
        self::assertNotEmpty($result->errorDetail);
    }

    public function testSkipsInvalidRows(): void
    {
        $path = $this->createTempCsv([
            [
                'identificacion' => '',
                'nombres' => '',
                'apellidos' => '',
                'email' => '',
                'telefono' => '',
                'fecha_ingreso' => '',
                'perfil' => '',
                'usuario' => '',
                'rol' => '',
                'password' => '',
            ],
            $this->validRow(),
        ]);

        $handler = $this->createHandler();
        $result = ($handler)(new ImportEmployeesCommand(filePath: $path));

        unlink($path);

        self::assertSame(1, $result->imported, 'Errors: ' . implode('; ', $result->errorDetail));
        self::assertSame(1, $result->errors, 'Errors: ' . implode('; ', $result->errorDetail));
        self::assertSame(0, $result->skipped, 'Errors: ' . implode('; ', $result->errorDetail));
    }
}
