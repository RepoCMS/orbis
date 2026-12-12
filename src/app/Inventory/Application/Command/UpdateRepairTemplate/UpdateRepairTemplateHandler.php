<?php

declare(strict_types=1);

namespace App\Inventory\Application\Command\UpdateRepairTemplate;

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

final readonly class UpdateRepairTemplateHandler
{
    public function __construct(
        private RepairTemplateRepositoryInterface $templateRepository,
        private RepairSuggestedPartRepositoryInterface $suggestedPartRepository,
        private ProductRepositoryInterface $productRepository,
        private IdGeneratorInterface $idGenerator,
        private TransactionManagerInterface $transactionManager,
    ) {
    }

    public function __invoke(UpdateRepairTemplateCommand $command): RepairTemplateIdValueObject
    {
        $template = $this->templateRepository->findById(new RepairTemplateIdValueObject($command->id))
            ?? throw new InvalidPartInputException('Plantilla de reparación no encontrada.');

        $this->transactionManager->begin();

        try {
            $template->update($command->name, $command->active);
            $this->templateRepository->save($template);

            if ($command->suggestedParts !== null) {
                $this->suggestedPartRepository->deleteByTemplate($template->id());
                $this->persistSuggestedParts($template, $command->suggestedParts);
            }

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
    private function persistSuggestedParts(RepairTemplate $template, array $suggestedParts): void
    {
        foreach ($suggestedParts as $index => $data) {
            $productId = new ProductIdValueObject($data['productId']);
            if ($this->productRepository->findById($productId) === null) {
                throw ProductNotFoundException::withId($data['productId']);
            }

            $role = $this->role($data['role']);

            $suggestedPart = RepairSuggestedPart::register(
                id: new RepairSuggestedPartIdValueObject($this->idGenerator->generate()),
                repairTemplateId: $template->id(),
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
