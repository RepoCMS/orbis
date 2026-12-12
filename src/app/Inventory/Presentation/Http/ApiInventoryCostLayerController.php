<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Command\RegisterPartCostLayer\RegisterPartCostLayerCommand;
use App\Inventory\Application\Command\RegisterPartCostLayer\RegisterPartCostLayerHandler;
use App\Inventory\Application\Exception\CostLayerNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\GetCostLayer\GetCostLayerHandler;
use App\Inventory\Application\Query\GetCostLayer\GetCostLayerQuery;
use App\Inventory\Application\Query\Response\CostLayerResponse;
use App\Shared\Exceptions\DomainException;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/cost-layers')]
final class ApiInventoryCostLayerController extends AbstractController
{
    #[IsGranted('inventory.cost.create')]
    #[Route('', name: 'api_inventory_cost_layers_create', methods: ['POST'])]
    public function create(
        Request $request,
        RegisterPartCostLayerHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        $receivedAtRaw = trim((string) ($payload['receivedAt'] ?? ''));

        if ($receivedAtRaw === '') {
            return $this->json(
                ['error' => 'La fecha de recepción es obligatoria.'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $receivedAt = new DateTimeImmutable($receivedAtRaw);
        } catch (\Exception) {
            return $this->json(
                ['error' => 'Formato de fecha de recepción inválido.'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $evidenceIds = $payload['evidenceIds'] ?? [];

        if (!is_array($evidenceIds)) {
            $evidenceIds = [];
        }

        $evidenceIds = array_values(array_filter(
            array_map(
                static fn (mixed $evidenceId): string => is_string($evidenceId) ? trim($evidenceId) : '',
                $evidenceIds,
            ),
            static fn (string $evidenceId): bool => $evidenceId !== '',
        ));

        try {
            $costLayer = ($handler)(new RegisterPartCostLayerCommand(
                productId: trim((string) ($payload['productId'] ?? '')),
                entryId: $this->payloadString($payload, 'entryId'),
                entryItemId: $this->payloadString($payload, 'entryItemId'),
                partInstanceId: $this->payloadString($payload, 'partInstanceId'),
                quantity: (int) ($payload['quantity'] ?? 0),
                unitCost: trim((string) ($payload['unitCost'] ?? '')),
                currency: trim((string) ($payload['currency'] ?? '')),
                exchangeRate: trim((string) ($payload['exchangeRate'] ?? '')),
                receivedAt: $receivedAt,
                source: trim((string) ($payload['source'] ?? '')),
                evidenceIds: $evidenceIds,
            ));

            return $this->json(['data' => CostLayerResponse::fromEntity($costLayer)], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.cost.view')]
    #[Route('/{id}', name: 'api_inventory_cost_layers_show', methods: ['GET'])]
    public function show(string $id, GetCostLayerHandler $handler): JsonResponse
    {
        try {
            return $this->json(['data' => ($handler)(new GetCostLayerQuery($id))]);
        } catch (CostLayerNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }
    }

    private function payloadString(array $payload, string $key): ?string
    {
        if (!isset($payload[$key])) {
            return null;
        }

        $value = trim((string) $payload[$key]);

        return $value === '' ? null : $value;
    }
}
