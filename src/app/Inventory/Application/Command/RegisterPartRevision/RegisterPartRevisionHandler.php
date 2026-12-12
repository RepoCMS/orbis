<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\RegisterPartRevision;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class RegisterPartRevisionHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private PartNumberRevisionRepositoryInterface $revisionRepository,
        private IdGeneratorInterface $idGenerator,
    ) {
    }

    public function __invoke(RegisterPartRevisionCommand $command): PartNumberRevisionIdValueObject
    {
        $productId = new ProductIdValueObject($command->productId);
        if ($this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->productId);
        }

        if ($this->revisionRepository->existsByProductPartNumberRevision(
            $productId,
            trim($command->partNumber),
            trim($command->revision),
        )) {
            throw new InvalidPartInputException(sprintf(
                'La revisión "%s" del número de parte "%s" ya existe.',
                $command->revision,
                $command->partNumber,
            ));
        }

        if ($this->revisionRepository->findActiveByProduct($productId) !== null) {
            throw new InvalidPartInputException(
                'El producto ya tiene una revisión activa; use el endpoint de supersede para reemplazarla.',
            );
        }

        $source = $this->source($command->source);
        $effectiveFrom = $this->date($command->effectiveFrom, 'effectiveFrom');
        $effectiveTo = $command->effectiveTo !== null ? $this->date($command->effectiveTo, 'effectiveTo') : null;

        $id = new PartNumberRevisionIdValueObject($this->idGenerator->generate());

        $revision = PartNumberRevision::register(
            id: $id,
            productId: $productId,
            partNumber: $command->partNumber,
            revision: $command->revision,
            source: $source,
            sourceVersion: $command->sourceVersion,
            effectiveFrom: $effectiveFrom,
            effectiveTo: $effectiveTo,
            notes: $command->notes,
        );

        $this->revisionRepository->save($revision);

        return $id;
    }

    private function source(string $value): PartNumberSource
    {
        try {
            return PartNumberSource::from($value);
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
