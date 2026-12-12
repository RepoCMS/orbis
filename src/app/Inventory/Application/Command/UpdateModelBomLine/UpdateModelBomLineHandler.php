<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateModelBomLine;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;

final readonly class UpdateModelBomLineHandler
{
    public function __construct(
        private ModelBomLineRepositoryInterface $bomLineRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(UpdateModelBomLineCommand $command): ModelBomLineIdValueObject
    {
        $current = $this->bomLineRepository->findById(new ModelBomLineIdValueObject($command->id))
            ?? throw new InvalidPartInputException('Línea de BOM no encontrada.');

        $effectiveTo = $this->date($command->effectiveTo);

        if (!$current->active()) {
            throw new InvalidPartInputException('La línea de BOM ya está cerrada.');
        }

        $this->transactionManager->begin();

        try {
            $current->close($effectiveTo);
            $this->bomLineRepository->save($current);

            $replacement = ModelBomLine::register(
                id: new ModelBomLineIdValueObject($this->idGenerator->generate()),
                scopeType: $current->scopeType(),
                partProductId: $current->partProductId(),
                quantity: $current->quantity(),
                effectiveFrom: $effectiveTo->modify('+1 day'),
                source: $current->source(),
                sourceVersion: $current->sourceVersion(),
                atmModelId: $current->atmModelId(),
                modelFamily: $current->modelFamily(),
                moduleType: $current->moduleType(),
                moduleNodeId: $current->moduleNodeId(),
                modulePath: $current->modulePath(),
                positionCode: $current->positionCode(),
                partLabel: $current->partLabel(),
                optional: $current->optional(),
                consumable: $current->consumable(),
                sourcePage: $current->sourcePage(),
            );

            $this->bomLineRepository->save($replacement);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $replacement->id();
    }

    private function date(string $value): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate('effectiveTo', $value);
        }
    }
}
