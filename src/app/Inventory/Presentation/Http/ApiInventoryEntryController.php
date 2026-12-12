<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\AddEntryItem\AddEntryItemCommand;
use App\Inventory\Application\Command\AddEntryItem\AddEntryItemHandler;
use App\Inventory\Application\Command\CancelEntry\CancelEntryCommand;
use App\Inventory\Application\Command\CancelEntry\CancelEntryHandler;
use App\Inventory\Application\Command\ConfirmEntry\ConfirmEntryCommand;
use App\Inventory\Application\Command\ConfirmEntry\ConfirmEntryHandler;
use App\Inventory\Application\Command\CreateEntry\CreateEntryCommand;
use App\Inventory\Application\Command\CreateEntry\CreateEntryHandler;
use App\Inventory\Application\Exception\DuplicateEntrySerialException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\EntryReferenceAlreadyExistsException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderItemNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Application\Exception\SerializedStockAlreadyExistsException;
use App\Inventory\Application\Query\FindEntryById\FindEntryByIdHandler;
use App\Inventory\Application\Query\ListEntries\ListEntriesHandler;
use App\Inventory\Domain\Enums\EntryItemCondition;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Enums\EntryStatus;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/entries')]
final class ApiInventoryEntryController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'api_inventory_entries_list', methods: ['GET'])]
    public function listEntries(
        Request $request,
        ListEntriesHandler $handler,
    ): JsonResponse {
        $status     = $this->queryString($request, 'status');
        $sourceType = $this->queryString($request, 'sourceType')
            ?? $this->queryString($request, 'source_type');
        $reference  = $this->queryString($request, 'reference');

        if ($status !== null && EntryStatus::tryFrom($status) === null) {
            return $this->json(['error' => 'Estado de entrada inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($sourceType !== null && EntrySourceType::tryFrom($sourceType) === null) {
            return $this->json(['error' => 'Origen de entrada inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['data' => $handler($status, $sourceType, $reference)]);
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'api_inventory_entries_create', methods: ['POST'])]
    public function createEntry(
        Request $request,
        CreateEntryHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        $user      = $this->getUser();
        $createdBy = $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';

        try {
            $entryId = ($handler)(new CreateEntryCommand(
                reference:       trim((string) ($payload['reference'] ?? '')),
                sourceType:      trim((string) ($payload['sourceType'] ?? '')),
                purchaseOrderId: $this->payloadString($payload, 'purchaseOrderId'),
                originReference: $this->payloadString($payload, 'originReference'),
                notes:           $this->payloadString($payload, 'notes'),
                totalCost:       $this->payloadString($payload, 'totalCost'),
                createdBy:       $createdBy,
            ));

            return $this->json(['data' => ['id' => (string) $entryId]], Response::HTTP_CREATED);
        } catch (EntryReferenceAlreadyExistsException | PurchaseOrderNotReceivableException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (PurchaseOrderNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'api_inventory_entries_show', methods: ['GET'])]
    public function showEntry(
        string $id,
        FindEntryByIdHandler $handler,
    ): JsonResponse {
        try {
            $data = $handler($id);

            return $this->json([
                'data' => [
                    'entry' => $data['entry'],
                    'items' => $data['items'],
                ],
            ]);
        } catch (EntryNotFoundException) {
            return $this->json(['error' => 'Entrada de inventario no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.create')]
    #[Route('/{id}/items', name: 'api_inventory_entries_add_item', methods: ['POST'])]
    public function addEntryItem(
        string $id,
        Request $request,
        AddEntryItemHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        $serialNumbers = $payload['serialNumbers'] ?? null;

        if (!is_array($serialNumbers)) {
            $serialNumbers = null;
        }

        $condition = EntryItemCondition::tryFrom(
            strtolower(trim((string) ($payload['condition'] ?? EntryItemCondition::GOOD->value))),
        );

        if ($condition === null) {
            return $this->json(
                ['error' => 'La condición del ítem debe ser good, damaged o incomplete.'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $itemIds = ($handler)(new AddEntryItemCommand(
                entryId:             $id,
                productId:           trim((string) ($payload['productId'] ?? '')),
                locationId:          trim((string) ($payload['locationId'] ?? '')),
                serialNumber:        $this->payloadString($payload, 'serialNumber'),
                serialNumbers:       $serialNumbers,
                quantity:            (int) ($payload['quantity'] ?? 1),
                purchaseOrderItemId: $this->payloadString($payload, 'purchaseOrderItemId'),
                unitCost:            $this->payloadString($payload, 'unitCost'),
                condition:           $condition,
                notes:               $this->payloadString($payload, 'notes'),
            ));

            return $this->json([
                'data' => ['itemIds' => array_map(static fn ($itemId) => (string) $itemId, $itemIds)],
            ], Response::HTTP_CREATED);
        } catch (EntryNotFoundException
            | ProductNotFoundException
            | LocationNotFoundException
            | PurchaseOrderItemNotFoundException $e
        ) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (SerializedStockAlreadyExistsException
            | DuplicateEntrySerialException
            | PurchaseOrderNotReceivableException $e
        ) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.create')]
    #[Route('/{id}/confirm', name: 'api_inventory_entries_confirm', methods: ['POST'])]
    public function confirmEntry(
        string $id,
        ConfirmEntryHandler $handler,
    ): JsonResponse {
        try {
            ($handler)(new ConfirmEntryCommand($id));

            return $this->json(['data' => ['id' => $id, 'status' => 'confirmed']]);
        } catch (EntryNotFoundException | PurchaseOrderNotReceivableException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (SerializedStockAlreadyExistsException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/cancel', name: 'api_inventory_entries_cancel', methods: ['POST'])]
    public function cancelEntry(
        string $id,
        CancelEntryHandler $handler,
    ): JsonResponse {
        try {
            ($handler)(new CancelEntryCommand($id));

            return $this->json(['data' => ['id' => $id, 'status' => 'cancelled']]);
        } catch (EntryNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = trim((string) $request->query->get($key, ''));

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadString(array $payload, string $key): ?string
    {
        if (!isset($payload[$key])) {
            return null;
        }

        $value = trim((string) $payload[$key]);

        return $value === '' ? null : $value;
    }
}
