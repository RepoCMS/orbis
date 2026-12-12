<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Command\CreateSupplier\CreateSupplierCommand;
use App\Inventory\Application\Command\CreateSupplier\CreateSupplierHandler;
use App\Inventory\Application\Command\UpdateSupplier\UpdateSupplierCommand;
use App\Inventory\Application\Command\UpdateSupplier\UpdateSupplierHandler;
use App\Inventory\Application\Exception\SupplierCodeAlreadyExistsException;
use App\Inventory\Application\Exception\SupplierNotFoundException;
use App\Inventory\Application\Query\FindSupplierById\FindSupplierByIdHandler;
use App\Inventory\Application\Query\FindSupplierById\FindSupplierByIdQuery;
use App\Inventory\Application\Query\ListSuppliers\ListSuppliersHandler;
use App\Inventory\Application\Query\ListSuppliers\ListSuppliersQuery;
use App\Inventory\Application\Query\Response\SupplierResponse;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory')]
final class ApiInventorySupplierController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('/suppliers', name: 'api_inventory_suppliers_list', methods: ['GET'])]
    public function list(
        Request $request,
        ListSuppliersHandler $handler,
    ): JsonResponse {
        $activeParam = $request->query->get('active');
        $active = $activeParam === null
            ? null
            : filter_var($activeParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $this->json(['data' => $handler(new ListSuppliersQuery($active))]);
    }

    #[IsGranted('inventory.manage')]
    #[Route('/suppliers', name: 'api_inventory_suppliers_create', methods: ['POST'])]
    public function create(
        Request $request,
        CreateSupplierHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $supplier = $handler(new CreateSupplierCommand(
                code: trim((string) ($payload['code'] ?? '')),
                name: trim((string) ($payload['name'] ?? '')),
                country: isset($payload['country']) ? trim((string) $payload['country']) : null,
                currency: trim((string) ($payload['currency'] ?? 'USD')),
                paymentTerms: isset($payload['paymentTerms']) ? trim((string) $payload['paymentTerms']) : null,
            ));

            return $this->json(
                ['data' => SupplierResponse::fromEntity($supplier)],
                Response::HTTP_CREATED,
            );
        } catch (SupplierCodeAlreadyExistsException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/suppliers/{id}', name: 'api_inventory_suppliers_show', methods: ['GET'])]
    public function show(
        string $id,
        FindSupplierByIdHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new FindSupplierByIdQuery($id))]);
        } catch (SupplierNotFoundException) {
            return $this->json(['error' => 'Proveedor no encontrado.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.manage')]
    #[Route('/suppliers/{id}', name: 'api_inventory_suppliers_update', methods: ['PUT'])]
    public function update(
        string $id,
        Request $request,
        UpdateSupplierHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $supplier = $handler(new UpdateSupplierCommand(
                supplierId: $id,
                name: trim((string) ($payload['name'] ?? '')),
                country: isset($payload['country']) ? trim((string) $payload['country']) : null,
                currency: trim((string) ($payload['currency'] ?? 'USD')),
                paymentTerms: isset($payload['paymentTerms']) ? trim((string) $payload['paymentTerms']) : null,
                active: isset($payload['active']) ? (bool) $payload['active'] : null,
            ));

            return $this->json(['data' => SupplierResponse::fromEntity($supplier)]);
        } catch (SupplierNotFoundException) {
            return $this->json(['error' => 'Proveedor no encontrado.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
