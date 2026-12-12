<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalBom;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Query\Response\TerminalBomPositionResponse;
use App\Inventory\Application\Query\Response\TerminalBomResponse;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use DateTimeImmutable;

final readonly class GetTerminalBomHandler
{
    public function __construct(
        private ModelBomLineRepositoryInterface $bomLineRepository,
        private PartInstallationRepositoryInterface $installationRepository,
        private ProductRepositoryInterface $productRepository,
    ) {
    }

    public function __invoke(GetTerminalBomQuery $query): TerminalBomResponse
    {
        $asOf = $this->date($query->asOf);

        $lines = $this->bomLineRepository->findEffective(
            asOf: $asOf,
            moduleType: null,
            positionCode: $query->positionCode,
        );

        $installations = $this->installationRepository->findByTerminalAssignment(
            $query->terminalAssignmentId,
            $query->modulePath,
            $query->positionCode,
            false,
        );

        $byPosition = [];
        foreach ($installations as $installation) {
            $byPosition[$this->positionKey($installation->modulePath(), $installation->positionCode())] = $installation;
        }

        usort($lines, static fn ($a, $b) => $b->scopeType()->priority() <=> $a->scopeType()->priority());

        $selected = [];
        foreach ($lines as $line) {
            if ($line->atmModelId() !== null) {
                continue;
            }

            $key = $line->modulePath() !== null || $line->positionCode() !== null
                ? $this->positionKey($line->modulePath(), $line->positionCode())
                : 'product|' . (string) $line->partProductId();

            if (!isset($selected[$key])) {
                $selected[$key] = $line;
            }
        }

        $positions = [];
        foreach ($selected as $line) {
            $modulePath = $line->modulePath();
            $positionCode = $line->positionCode();

            if ($query->modulePath !== null && $modulePath !== null && $modulePath !== $query->modulePath) {
                continue;
            }

            $installation = $byPosition[$this->positionKey($modulePath, $positionCode)] ?? null;
            $product = $this->productRepository->findById($line->partProductId());

            $status = 'missing';
            if ($installation !== null) {
                $status = $installation->status()->value === 'estimated' ? 'estimated' : 'registered';
            }

            $positions[] = new TerminalBomPositionResponse(
                modulePath: $modulePath,
                positionCode: $positionCode,
                partProductId: (string) $line->partProductId(),
                partNumber: $product !== null ? (string) $product->productCode() : null,
                partLabel: $line->partLabel(),
                expectedQuantity: $line->quantity(),
                optional: $line->optional(),
                installedPartInstanceId: $installation?->partInstanceId() !== null
                    ? (string) $installation->partInstanceId()
                    : null,
                installedSerial: $installation?->partSerialSnapshot(),
                status: $status,
            );
        }

        return new TerminalBomResponse(
            terminalAssignmentId: $query->terminalAssignmentId,
            asOf: $asOf->format('Y-m-d'),
            partialHistory: $installations === [],
            positions: $positions,
        );
    }

    private function positionKey(?string $modulePath, ?string $positionCode): string
    {
        return ($modulePath ?? '') . '|' . ($positionCode ?? '');
    }

    private function date(?string $value): DateTimeImmutable
    {
        if ($value === null) {
            return new DateTimeImmutable('today');
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('asOf', $value);
        }
    }
}
