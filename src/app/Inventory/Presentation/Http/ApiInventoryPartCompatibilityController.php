<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\CreatePartCompatibility\CreatePartCompatibilityCommand;
use App\Inventory\Application\Command\CreatePartCompatibility\CreatePartCompatibilityHandler;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/part-compatibilities')]
final class ApiInventoryPartCompatibilityController extends AbstractController
{
    #[IsGranted('inventory.manage')]
    #[Route('', name: 'api_inventory_part_compatibility_create', methods: ['POST'])]
    public function create(Request $request, CreatePartCompatibilityHandler $handler): JsonResponse
    {
        $payload = $request->toArray();

        try {
            $id = $handler(new CreatePartCompatibilityCommand(
                partProductId: (string) ($payload['partProductId'] ?? ''),
                compatibleProductId: (string) ($payload['compatibleProductId'] ?? ''),
                relation: (string) ($payload['relation'] ?? ''),
                actorId: $this->userId(),
                notes: isset($payload['notes']) ? (string) $payload['notes'] : null,
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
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
}
