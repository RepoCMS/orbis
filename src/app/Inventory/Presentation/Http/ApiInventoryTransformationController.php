<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\TransformPart\TransformPartCommand;
use App\Inventory\Application\Command\TransformPart\TransformPartHandler;
use App\Inventory\Application\Exception\DuplicatePartSerialException;
use App\Inventory\Application\Exception\DuplicateSourceStockException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\FindTransformationById\FindTransformationByIdHandler;
use App\Inventory\Application\Query\ListTransformations\ListTransformationsHandler;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/transformations')]
final class ApiInventoryTransformationController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'api_inventory_transformations_list', methods: ['GET'])]
    public function list(
        ListTransformationsHandler $handler,
    ): JsonResponse {
        return $this->json(['data' => $handler()]);
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'api_inventory_transformations_create', methods: ['POST'])]
    public function create(
        Request $request,
        TransformPartHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $transformationId = $handler(new TransformPartCommand(
                sourcePartInstanceId: null,
                serializedStockId: trim((string) ($payload['outgoingSerializedStockId'] ?? '')),
                laboratoryId: trim((string) ($payload['locationId'] ?? '')),
                newProductId: isset($payload['incomingProductId']) ? trim((string) $payload['incomingProductId']) : null,
                newSerialNumber: trim((string) ($payload['incomingSerialNumber'] ?? '')),
                reason: isset($payload['notes']) ? trim((string) $payload['notes']) : '',
                performedById: trim((string) ($payload['performedById'] ?? '')) ?: $this->userId(),
                evidenceIds: [],
                approvedBy: null,
            ));

            return $this->json(
                ['data' => [
                    'serializedStockId' => trim((string) ($payload['outgoingSerializedStockId'] ?? '')),
                    'transformationId' => (string) $transformationId,
                ]],
                Response::HTTP_CREATED,
            );
        } catch (ApplicationException | DomainException | \InvalidArgumentException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'api_inventory_transformations_show', methods: ['GET'])]
    public function show(
        string $id,
        FindTransformationByIdHandler $handler,
    ): JsonResponse {
        try {
            $transformation = $handler($id);

            return $this->json(['data' => $transformation]);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => 'Transformación no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    private function errorResponse(\Throwable $e): JsonResponse
    {
        $status = match (true) {
            $e instanceof PartInstanceNotFoundException,
            $e instanceof PartNumberRevisionNotFoundException,
            $e instanceof ProductNotFoundException => Response::HTTP_NOT_FOUND,
            $e instanceof DuplicatePartSerialException,
            $e instanceof DuplicateSourceStockException => Response::HTTP_CONFLICT,
            default => Response::HTTP_UNPROCESSABLE_ENTITY,
        };

        return $this->json(['error' => $e->getMessage()], $status);
    }

    private function userId(): string
    {
        $user = $this->getUser();

        return $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';
    }
}
