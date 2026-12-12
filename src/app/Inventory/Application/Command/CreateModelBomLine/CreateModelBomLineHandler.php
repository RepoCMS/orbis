<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateModelBomLine;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Enums\BomSource;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class CreateModelBomLineHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private ModelBomLineRepositoryInterface $bomLineRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(CreateModelBomLineCommand $command): ModelBomLineIdValueObject
    {
        $productId = new ProductIdValueObject($command->partProductId);
        if ($this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->partProductId);
        }

        $scopeType = $this->scopeType($command->scopeType);
        $source = $this->source($command->source);
        $effectiveFrom = $this->date($command->effectiveFrom, 'effectiveFrom');
        $effectiveTo = $command->effectiveTo !== null ? $this->date($command->effectiveTo, 'effectiveTo') : null;

        $line = ModelBomLine::register(
            id: new ModelBomLineIdValueObject($this->idGenerator->generate()),
            scopeType: $scopeType,
            partProductId: $productId,
            quantity: $command->quantity,
            effectiveFrom: $effectiveFrom,
            source: $source,
            sourceVersion: $command->sourceVersion,
            atmModelId: $command->atmModelId,
            modelFamily: $command->modelFamily,
            moduleType: $command->moduleType,
            moduleNodeId: $command->moduleNodeId,
            modulePath: $command->modulePath,
            positionCode: $command->positionCode,
            partLabel: $command->partLabel,
            optional: $command->optional,
            consumable: $command->consumable,
            effectiveTo: $effectiveTo,
            sourcePage: $command->sourcePage,
        );

        $this->bomLineRepository->save($line);

        return $line->id();
    }

    private function scopeType(string $value): BomScopeType
    {
        try {
            return BomScopeType::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('scopeType', $value);
        }
    }

    private function source(string $value): BomSource
    {
        try {
            return BomSource::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('source', $value);
        }
    }

    private function date(string $value, string $field): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate($field, $value);
        }
    }
}
