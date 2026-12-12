<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\CreateRepairTemplate\CreateRepairTemplateCommand;
use App\Inventory\Application\Command\CreateRepairTemplate\CreateRepairTemplateHandler;
use App\Inventory\Application\Command\UpdateRepairTemplate\UpdateRepairTemplateCommand;
use App\Inventory\Application\Command\UpdateRepairTemplate\UpdateRepairTemplateHandler;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/repair-templates')]
final class ApiInventoryRepairTemplateController extends AbstractController
{
    #[IsGranted('inventory.manage')]
    #[Route('', name: 'api_inventory_repair_template_create', methods: ['POST'])]
    public function create(Request $request, CreateRepairTemplateHandler $handler): JsonResponse
    {
        $payload = $request->toArray();

        try {
            $id = $handler(new CreateRepairTemplateCommand(
                code: (string) ($payload['code'] ?? ''),
                name: (string) ($payload['name'] ?? ''),
                actorId: $this->userId(),
                appliesToProductId: isset($payload['appliesToProductId']) ? (string) $payload['appliesToProductId'] : null,
                appliesToModelId: isset($payload['appliesToModelId']) ? (string) $payload['appliesToModelId'] : null,
                moduleType: isset($payload['moduleType']) ? (string) $payload['moduleType'] : null,
                diagnosisCode: isset($payload['diagnosisCode']) ? (string) $payload['diagnosisCode'] : null,
                suggestedParts: $this->suggestedParts($payload),
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.manage')]
    #[Route('/{id}', name: 'api_inventory_repair_template_update', methods: ['PATCH'])]
    public function update(string $id, Request $request, UpdateRepairTemplateHandler $handler): JsonResponse
    {
        $payload = $request->toArray();

        try {
            $templateId = $handler(new UpdateRepairTemplateCommand(
                id: $id,
                actorId: $this->userId(),
                name: isset($payload['name']) ? (string) $payload['name'] : null,
                active: isset($payload['active']) ? (bool) $payload['active'] : null,
                suggestedParts: array_key_exists('suggestedParts', $payload) ? $this->suggestedParts($payload) : null,
            ));

            return $this->json(['data' => ['id' => (string) $templateId]]);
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

    /**
     * @param array<string, mixed> $payload
     * @return list<array{productId:string,role:string,quantity:int,order?:int,notes?:?string,bomLineId?:?string}>
     */
    private function suggestedParts(array $payload): array
    {
        $parts = [];

        foreach ((array) ($payload['suggestedParts'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $part = [
                'productId' => (string) ($item['productId'] ?? ''),
                'role' => (string) ($item['role'] ?? ''),
                'quantity' => (int) ($item['quantity'] ?? 0),
                'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
                'bomLineId' => isset($item['bomLineId']) ? (string) $item['bomLineId'] : null,
            ];

            if (isset($item['order'])) {
                $part['order'] = (int) $item['order'];
            }

            $parts[] = $part;
        }

        return $parts;
    }
}
