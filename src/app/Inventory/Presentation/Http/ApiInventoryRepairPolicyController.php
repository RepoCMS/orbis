<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\SetRepairPolicy\SetRepairPolicyCommand;
use App\Inventory\Application\Command\SetRepairPolicy\SetRepairPolicyHandler;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\ListRepairPolicies\ListRepairPoliciesHandler;
use App\Inventory\Application\Query\ListRepairPolicies\ListRepairPoliciesQuery;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/repair-policies')]
final class ApiInventoryRepairPolicyController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'api_inventory_repair_policies_list', methods: ['GET'])]
    public function list(
        Request $request,
        ListRepairPoliciesHandler $handler,
    ): JsonResponse {
        $productId = $request->query->get('productId');
        $category = $request->query->get('category');

        return $this->json(['data' => $handler(new ListRepairPoliciesQuery(
            productId: $productId !== null ? (string) $productId : null,
            category:  $category !== null ? (string) $category : null,
        ))->policies]);
    }

    #[IsGranted('inventory.manage')]
    #[Route('', name: 'api_inventory_repair_policies_set', methods: ['PUT'])]
    public function set(
        Request $request,
        SetRepairPolicyHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $id = $handler(new SetRepairPolicyCommand(
                productId:             isset($payload['productId']) ? trim((string) $payload['productId']) : null,
                category:              isset($payload['category']) ? trim((string) $payload['category']) : null,
                maxRepairs:            (int) ($payload['maxRepairs'] ?? 5),
                requiresApprovalAfter: isset($payload['requiresApprovalAfter']) ? (int) $payload['requiresApprovalAfter'] : null,
                active:                (bool) ($payload['active'] ?? true),
                actorId:               $this->userId(),
            ));

            return $this->json(['data' => ['id' => (string) $id]]);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], 404);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }
    }

    private function userId(): string
    {
        $user = $this->getUser();

        return $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';
    }
}
