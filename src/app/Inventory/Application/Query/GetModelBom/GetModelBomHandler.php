<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetModelBom;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Query\Response\ModelBomLineResponse;
use App\Inventory\Application\Query\Response\ModelBomResponse;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use DateTimeImmutable;

final readonly class GetModelBomHandler
{
    public function __construct(
        private ModelBomLineRepositoryInterface $bomLineRepository,
        private ProductRepositoryInterface $productRepository,
    ) {
    }

    public function __invoke(GetModelBomQuery $query): ModelBomResponse
    {
        $asOf = $this->date($query->asOf);
        $scopeType = $query->scopeType !== null ? $this->scopeType($query->scopeType) : null;

        $lines = $this->bomLineRepository->findEffective(
            asOf: $asOf,
            scopeType: $scopeType,
            atmModelId: $query->atmModelId,
            modelFamily: $query->modelFamily,
            moduleType: $query->moduleType,
            moduleNodeId: $query->moduleNodeId,
            positionCode: $query->positionCode,
        );

        usort($lines, static fn ($a, $b) => $b->scopeType()->priority() <=> $a->scopeType()->priority());

        $selected = [];
        foreach ($lines as $line) {
            $key = $line->modulePath() !== null || $line->positionCode() !== null
                ? implode('|', [$line->modulePath() ?? '', $line->positionCode() ?? ''])
                : 'product|' . (string) $line->partProductId();

            if (isset($selected[$key])) {
                continue;
            }

            $selected[$key] = $line;
        }

        $responses = [];
        foreach ($selected as $line) {
            $product = $this->productRepository->findById($line->partProductId());
            $responses[] = ModelBomLineResponse::fromEntity(
                $line,
                $product !== null ? (string) $product->productCode() : null,
            );
        }

        return new ModelBomResponse(
            asOf: $asOf->format('Y-m-d'),
            lines: $responses,
        );
    }

    private function scopeType(string $value): BomScopeType
    {
        try {
            return BomScopeType::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('scopeType', $value);
        }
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
