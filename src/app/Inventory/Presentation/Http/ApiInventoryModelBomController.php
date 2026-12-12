<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\CreateModelBomLine\CreateModelBomLineCommand;
use App\Inventory\Application\Command\CreateModelBomLine\CreateModelBomLineHandler;
use App\Inventory\Application\Command\UpdateModelBomLine\UpdateModelBomLineCommand;
use App\Inventory\Application\Command\UpdateModelBomLine\UpdateModelBomLineHandler;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\GetModelBom\GetModelBomHandler;
use App\Inventory\Application\Query\GetModelBom\GetModelBomQuery;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory')]
final class ApiInventoryModelBomController extends AbstractController
{
    #[IsGranted('inventory.manage')]
    #[Route('/model-bom-lines', name: 'api_inventory_model_bom_create', methods: ['POST'])]
    public function create(Request $request, CreateModelBomLineHandler $handler): JsonResponse
    {
        $payload = $request->toArray();

        try {
            $id = $handler(new CreateModelBomLineCommand(
                scopeType: (string) ($payload['scopeType'] ?? ''),
                partProductId: (string) ($payload['partProductId'] ?? ''),
                quantity: (int) ($payload['quantity'] ?? 0),
                effectiveFrom: (string) ($payload['effectiveFrom'] ?? ''),
                source: (string) ($payload['source'] ?? ''),
                actorId: $this->userId(),
                sourceVersion: isset($payload['sourceVersion']) ? (string) $payload['sourceVersion'] : null,
                atmModelId: isset($payload['atmModelId']) ? (string) $payload['atmModelId'] : null,
                modelFamily: isset($payload['modelFamily']) ? (string) $payload['modelFamily'] : null,
                moduleType: isset($payload['moduleType']) ? (string) $payload['moduleType'] : null,
                moduleNodeId: isset($payload['moduleNodeId']) ? (string) $payload['moduleNodeId'] : null,
                modulePath: isset($payload['modulePath']) ? (string) $payload['modulePath'] : null,
                positionCode: isset($payload['positionCode']) ? (string) $payload['positionCode'] : null,
                partLabel: isset($payload['partLabel']) ? (string) $payload['partLabel'] : null,
                optional: (bool) ($payload['optional'] ?? false),
                consumable: (bool) ($payload['consumable'] ?? false),
                effectiveTo: isset($payload['effectiveTo']) ? (string) $payload['effectiveTo'] : null,
                sourcePage: isset($payload['sourcePage']) ? (int) $payload['sourcePage'] : null,
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.manage')]
    #[Route('/model-bom-lines/{id}', name: 'api_inventory_model_bom_update', methods: ['PATCH'])]
    public function update(string $id, Request $request, UpdateModelBomLineHandler $handler): JsonResponse
    {
        $payload = $request->toArray();

        try {
            $newId = $handler(new UpdateModelBomLineCommand(
                id: $id,
                effectiveTo: (string) ($payload['effectiveTo'] ?? ''),
                reason: (string) ($payload['reason'] ?? ''),
                actorId: $this->userId(),
            ));

            return $this->json(['data' => ['id' => (string) $newId]], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/models/{model}/bom', name: 'api_inventory_model_bom_show', methods: ['GET'])]
    public function show(string $model, Request $request, GetModelBomHandler $handler): JsonResponse
    {
        try {
            return $this->json(['data' => $handler(new GetModelBomQuery(
                atmModelId: $model,
                scopeType: $this->nullableString($request, 'scopeType'),
                modelFamily: $this->nullableString($request, 'modelFamily'),
                moduleType: $this->nullableString($request, 'moduleType'),
                moduleNodeId: $this->nullableString($request, 'moduleNodeId'),
                positionCode: $this->nullableString($request, 'positionCode'),
                asOf: $this->nullableString($request, 'asOf'),
            ))]);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function userId(): string
    {
        $user = $this->getUser();

        return $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';
    }

    private function nullableString(Request $request, string $key): ?string
    {
        $value = $request->query->get($key);

        return $value !== null ? (string) $value : null;
    }
}
