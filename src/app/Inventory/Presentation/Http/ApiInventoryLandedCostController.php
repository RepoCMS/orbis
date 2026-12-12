<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Command\AllocateLandedCost\AllocateLandedCostCommand;
use App\Inventory\Application\Command\AllocateLandedCost\AllocateLandedCostHandler;
use App\Inventory\Application\Command\RegisterLandedCost\RegisterLandedCostCommand;
use App\Inventory\Application\Command\RegisterLandedCost\RegisterLandedCostHandler;
use App\Inventory\Application\Exception\CostLayerNotFoundException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\LandedCostNotFoundException;
use App\Inventory\Application\Query\GetLandedCostBreakdown\GetLandedCostBreakdownHandler;
use App\Inventory\Application\Query\GetLandedCostBreakdown\GetLandedCostBreakdownQuery;
use App\Inventory\Application\Query\Response\LandedCostResponse;
use App\Inventory\Domain\Exceptions\InvalidLandedCostException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory')]
final class ApiInventoryLandedCostController extends AbstractController
{
    #[IsGranted('inventory.cost.create')]
    #[Route('/entries/{id}/landed-costs', name: 'api_inventory_landed_costs_create', methods: ['POST'])]
    public function create(
        string $id,
        Request $request,
        RegisterLandedCostHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $landedCost = ($handler)(new RegisterLandedCostCommand(
                entryId: $id,
                type: trim((string) ($payload['type'] ?? '')),
                amount: trim((string) ($payload['amount'] ?? '')),
                currency: trim((string) ($payload['currency'] ?? '')),
                exchangeRate: trim((string) ($payload['exchangeRate'] ?? '')),
                allocationMethod: trim((string) ($payload['allocationMethod'] ?? '')),
                documentReference: $this->payloadString($payload, 'documentReference'),
                recoverableTax: (bool) ($payload['recoverableTax'] ?? false),
                notes: $this->payloadString($payload, 'notes'),
            ));

            return $this->json(['data' => LandedCostResponse::fromEntity($landedCost)], Response::HTTP_CREATED);
        } catch (EntryNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.cost.allocate')]
    #[Route('/landed-costs/{id}/allocate', name: 'api_inventory_landed_costs_allocate', methods: ['POST'])]
    public function allocate(
        string $id,
        Request $request,
        AllocateLandedCostHandler $handler,
    ): JsonResponse {
        $payload = $request->getContent() === '' ? [] : $request->toArray();
        $method = $this->payloadString($payload, 'method');

        try {
            $landedCost = ($handler)(new AllocateLandedCostCommand($id, $method));

            return $this->json(['data' => LandedCostResponse::fromEntity($landedCost)]);
        } catch (LandedCostNotFoundException | CostLayerNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (InvalidLandedCostException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.cost.view')]
    #[Route('/entries/{id}/landed-costs', name: 'api_inventory_landed_costs_breakdown', methods: ['GET'])]
    public function breakdown(
        string $id,
        GetLandedCostBreakdownHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => ($handler)(new GetLandedCostBreakdownQuery($id))]);
        } catch (EntryNotFoundException $e) {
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
