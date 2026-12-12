<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Client\Domain\Repositories\TerminalAssignmentRepositoryInterface;
use App\Inventory\Application\Command\ImportTerminalParts\ImportTerminalPartsCommand;
use App\Inventory\Application\Command\ImportTerminalParts\ImportTerminalPartsHandler;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineHandler;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Infrastructure\Import\TerminalPartBaselineCsvFileParser;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Shared\Infrastructure\Import\CsvFileParser;
use PHPUnit\Framework\TestCase;

final class ImportTerminalPartsHandlerTest extends TestCase
{
    private ?string $file = null;

    protected function tearDown(): void
    {
        if ($this->file !== null && file_exists($this->file)) {
            unlink($this->file);
        }
    }

    public function testDryRunCountsRowsWithoutPersisting(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'terminal-parts-');
        file_put_contents($this->file, implode("\n", [
            'terminal_assignment_id,part_instance_id,part_number,serial_number,module_path,position_code,installed_at,source,status',
            '01HZ0000000000000000000500,,PN-1,SN-1,dispenser,A,2026-01-01 10:00:00,import,estimated',
            '01HZ0000000000000000000500,,PN-2,SN-2,dispenser,B,2026-01-01 10:00:00,import,estimated',
        ]));

        $result = $this->handler()(new ImportTerminalPartsCommand(
            filePath: $this->file,
            actorId: '01HZ0000000000000000000502',
            dryRun: true,
        ));

        self::assertSame(2, $result->imported);
        self::assertSame(0, $result->errors);
        self::assertSame([], $result->errorDetail);
    }

    public function testMissingHeadersAreReported(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'terminal-parts-');
        file_put_contents($this->file, "part_number,serial_number\nPN-1,SN-1\n");

        $result = $this->handler()(new ImportTerminalPartsCommand(
            filePath: $this->file,
            actorId: '01HZ0000000000000000000502',
            dryRun: true,
        ));

        self::assertSame(0, $result->imported);
        self::assertSame(0, $result->errors);
        self::assertStringContainsString('Cabeceras faltantes', $result->errorDetail[0]);
    }

    private function handler(): ImportTerminalPartsHandler
    {
        $baselineHandler = new RegisterTerminalPartBaselineHandler(
            $this->createMock(PartInstanceRepositoryInterface::class),
            $this->createMock(PartInstallationRepositoryInterface::class),
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(PartNumberRevisionRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $this->createMock(TerminalAssignmentRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $this->createMock(TransactionManagerInterface::class),
        );

        return new ImportTerminalPartsHandler(
            new TerminalPartBaselineCsvFileParser(new CsvFileParser()),
            $baselineHandler,
        );
    }
}
