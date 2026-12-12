<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\CreateRepairTemplate;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Domain\Entities\RepairSuggestedPart;
use App\Inventory\Domain\Entities\RepairTemplate;
use App\Inventory\Domain\Enums\SuggestedPartRole;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairSuggestedPartRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairTemplateRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairSuggestedPartIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairTemplateIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;

final readonly class CreateRepairTemplateHandler
{
    public function __construct(
        private ProductRepositoryInterface $productRepository,
        private RepairTemplateRepositoryInterface $templateRepository,
        private RepairSuggestedPartRepositoryInterface $suggestedPartRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(CreateRepairTemplateCommand $command): RepairTemplateIdValueObject
    {
        if ($this->templateRepository->findByCode($command->code) !== null) {
            throw new InvalidPartInputException(sprintf('Ya existe una plantilla con el código "%s".', $command->code));
        }

        $productId = $command->appliesToProductId !== null
            ? new ProductIdValueObject($command->appliesToProductId)
            : null;

        if ($productId !== null && $this->productRepository->findById($productId) === null) {
            throw ProductNotFoundException::withId($command->appliesToProductId);
        }

        $template = RepairTemplate::register(
            id: new RepairTemplateIdValueObject($this->idGenerator->generate()),
            code: $command->code,
            name: $command->name,
            appliesToProductId: $productId,
            appliesToModelId: $command->appliesToModelId,
            moduleType: $command->moduleType,
            diagnosisCode: $command->diagnosisCode,
        );

        $this->transactionManager->begin();

        try {
            $this->templateRepository->save($template);
            $this->persistSuggestedParts($template->id(), $command->suggestedParts);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return $template->id();
    }

    /**
     * @param list<array{productId:string,role:string,quantity:int,order?:int,notes?:?string,bomLineId?:?string}> $suggestedParts
     */
    private function persistSuggestedParts(RepairTemplateIdValueObject $templateId, array $suggestedParts): void
    {
        foreach ($suggestedParts as $index => $data) {
            $productId = new ProductIdValueObject($data['productId']);
            if ($this->productRepository->findById($productId) === null) {
                throw ProductNotFoundException::withId($data['productId']);
            }

            $role = $this->role($data['role']);

            $suggestedPart = RepairSuggestedPart::register(
                id: new RepairSuggestedPartIdValueObject($this->idGenerator->generate()),
                repairTemplateId: $templateId,
                productId: $productId,
                role: $role,
                quantity: (int) $data['quantity'],
                order: (int) ($data['order'] ?? $index),
                bomLineId: $data['bomLineId'] ?? null,
                notes: $data['notes'] ?? null,
            );

            $this->suggestedPartRepository->save($suggestedPart);
        }
    }

    private function role(string $value): SuggestedPartRole
    {
        try {
            return SuggestedPartRole::from($value);
        } catch (\ValueError) {
            throw InvalidPartInputException::invalidEnum('role', $value);
        }
    }
}
