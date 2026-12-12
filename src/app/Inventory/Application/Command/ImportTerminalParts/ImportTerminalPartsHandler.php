<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\ImportTerminalParts;

use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineCommand;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineHandler;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\TerminalBaselineItem;
use App\Inventory\Infrastructure\Import\TerminalPartBaselineCsvFileParser;
use App\Shared\Application\Import\ImportResult;

final readonly class ImportTerminalPartsHandler
{
    public function __construct(
        private TerminalPartBaselineCsvFileParser $parser,
        private RegisterTerminalPartBaselineHandler $baselineHandler,
    ) {
    }

    public function __invoke(ImportTerminalPartsCommand $command): ImportResult
    {
        $rows = $this->parser->parse($command->filePath);

        if ($rows === []) {
            return new ImportResult(0, 0, 0, ['Archivo vacío o sin datos']);
        }

        $missingHeaders = $this->parser->validateHeaders(array_keys($rows[0]));
        if ($missingHeaders !== []) {
            return new ImportResult(0, 0, 0, [
                sprintf('Cabeceras faltantes: %s', implode(', ', $missingHeaders)),
            ]);
        }

        $imported = 0;
        $errors = 0;
        $skipped = 0;
        $errorDetail = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;
            $terminalAssignmentId = trim((string) ($row['terminal_assignment_id'] ?? ''));
            $modulePath = trim((string) ($row['module_path'] ?? ''));

            if ($terminalAssignmentId === '') {
                ++$errors;
                $errorDetail[] = sprintf('Fila %d: terminal_assignment_id es obligatorio.', $rowNumber);
                continue;
            }

            if ($modulePath === '') {
                ++$errors;
                $errorDetail[] = sprintf('Fila %d: module_path es obligatorio.', $rowNumber);
                continue;
            }

            $partInstanceId = $this->value($row, 'part_instance_id');
            $partNumber = $this->value($row, 'part_number');
            $serial = $this->value($row, 'serial_number');

            if ($partInstanceId === null && ($partNumber === null || $serial === null)) {
                ++$errors;
                $errorDetail[] = sprintf(
                    'Fila %d: se requiere part_instance_id o los snapshots part_number/serial_number.',
                    $rowNumber,
                );
                continue;
            }

            if ($command->dryRun) {
                ++$imported;
                continue;
            }

            try {
                ($this->baselineHandler)(new RegisterTerminalPartBaselineCommand(
                    terminalAssignmentId: $terminalAssignmentId,
                    actorId: $command->actorId,
                    items: [new TerminalBaselineItem(
                        partInstanceId: $partInstanceId,
                        partNumberSnapshot: $partNumber,
                        partSerialSnapshot: $serial,
                        modulePath: $modulePath,
                        positionCode: $this->value($row, 'position_code'),
                        source: $this->value($row, 'source') ?? 'import',
                        status: $this->value($row, 'status'),
                        moduleNodeId: $this->value($row, 'module_node_id'),
                        installedAt: $this->value($row, 'installed_at'),
                    )],
                ));
                ++$imported;
            } catch (\Throwable $e) {
                ++$errors;
                $errorDetail[] = sprintf('Fila %d: %s', $rowNumber, $e->getMessage());
            }
        }

        return new ImportResult(
            imported: $imported,
            errors: $errors,
            skipped: $skipped,
            errorDetail: $errorDetail,
        );
    }

    /** @param array<string, mixed> $row */
    private function value(array $row, string $key): ?string
    {
        if (!isset($row[$key])) {
            return null;
        }

        $value = trim((string) $row[$key]);

        return $value !== '' ? $value : null;
    }
}
