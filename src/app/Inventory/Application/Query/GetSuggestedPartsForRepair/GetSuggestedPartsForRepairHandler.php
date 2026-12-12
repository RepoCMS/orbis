<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetSuggestedPartsForRepair;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\Response\SuggestedPartResponse;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\SerializedStockStatus;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\PartCompatibilityRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairSuggestedPartRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairTemplateRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\RepairIdValueObject;
use DateTimeImmutable;

final readonly class GetSuggestedPartsForRepairHandler
{
    public function __construct(
        private RepairRepositoryInterface $repairRepository,
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartCompatibilityRepositoryInterface $compatibilityRepository,
        private RepairTemplateRepositoryInterface $templateRepository,
        private RepairSuggestedPartRepositoryInterface $suggestedPartRepository,
        private ModelBomLineRepositoryInterface $bomLineRepository,
        private ProductRepositoryInterface $productRepository,
        private SerializedStockRepositoryInterface $serializedStockRepository,
    ) {
    }

    /** @return list<SuggestedPartResponse> */
    public function __invoke(GetSuggestedPartsForRepairQuery $query): array
    {
        $part = $this->resolvePart($query);
        $responses = [];

        foreach ($this->templateRepository->findActiveMatching(
            productId: $part->productId(),
            moduleType: $query->moduleType,
            diagnosisCode: $query->diagnosisCode,
        ) as $template) {
            foreach ($this->suggestedPartRepository->findByTemplate($template->id()) as $suggested) {
                $responses[] = $this->response(
                    productId: $suggested->productId(),
                    source: 'template',
                    role: $suggested->role()->value,
                    quantity: $suggested->quantity(),
                    notes: $suggested->notes(),
                );
            }
        }

        foreach ($this->bomLineRepository->findEffective(new DateTimeImmutable('today'), moduleType: $query->moduleType) as $line) {
            $responses[] = $this->response(
                productId: $line->partProductId(),
                source: 'bom',
                role: $line->consumable() ? 'consumable' : 'optional',
                quantity: $line->quantity(),
                notes: $line->partLabel(),
            );
        }

        foreach ($this->compatibilityRepository->findActiveByProduct($part->productId()) as $compatibility) {
            $responses[] = $this->response(
                productId: $compatibility->compatibleProductId(),
                source: 'compatibility',
                role: 'optional',
                quantity: 1,
                notes: $compatibility->notes(),
            );
        }

        $deduplicated = [];
        foreach ($responses as $response) {
            $key = $response->source . '|' . $response->productId;
            $deduplicated[$key] = $response;
        }

        return array_values($deduplicated);
    }

    private function resolvePart(GetSuggestedPartsForRepairQuery $query): PartInstance
    {
        if ($query->repairId !== null) {
            $repair = $this->repairRepository->findById(new RepairIdValueObject($query->repairId))
                ?? throw new InvalidPartInputException('Reparación no encontrada.');

            if ($repair->partInstanceId() === null) {
                throw new InvalidPartInputException('La reparación no tiene una parte asociada.');
            }

            return $this->partInstanceRepository->findById($repair->partInstanceId())
                ?? throw PartInstanceNotFoundException::withId((string) $repair->partInstanceId());
        }

        if ($query->partInstanceId !== null) {
            return $this->partInstanceRepository->findById(new PartInstanceIdValueObject($query->partInstanceId))
                ?? throw PartInstanceNotFoundException::withId($query->partInstanceId);
        }

        throw new InvalidPartInputException('Se requiere repairId o partInstanceId.');
    }

    private function response(
        ProductIdValueObject $productId,
        string $source,
        string $role,
        int $quantity,
        ?string $notes,
    ): SuggestedPartResponse {
        $product = $this->productRepository->findById($productId);
        $available = 0;

        foreach ($this->serializedStockRepository->findByProduct($productId) as $stock) {
            if ($stock->status() === SerializedStockStatus::AVAILABLE) {
                ++$available;
            }
        }

        return new SuggestedPartResponse(
            productId: (string) $productId,
            partNumber: $product !== null ? (string) $product->productCode() : null,
            description: $product?->description(),
            source: $source,
            role: $role,
            quantity: $quantity,
            availableQuantity: $available,
            notes: $notes,
        );
    }
}
