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
use App\Inventory\Application\Command\DeleteEntryItem\DeleteEntryItemCommand;
use App\Inventory\Application\Command\DeleteEntryItem\DeleteEntryItemHandler;
use App\Inventory\Application\Command\UpdateEntry\UpdateEntryCommand;
use App\Inventory\Application\Command\UpdateEntry\UpdateEntryHandler;
use App\Inventory\Application\Exception\DuplicateEntrySerialException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Exception\EntryReferenceAlreadyExistsException;
use App\Inventory\Application\Exception\PurchaseOrderNotFoundException;
use App\Inventory\Application\Exception\PurchaseOrderNotReceivableException;
use App\Inventory\Application\Exception\SerializedStockAlreadyExistsException;
use App\Inventory\Application\Query\FindEntryById\FindEntryByIdHandler;
use App\Inventory\Application\Query\FindPurchaseOrderById\FindPurchaseOrderByIdHandler;
use App\Inventory\Application\Query\ListEntries\ListEntriesHandler;
use App\Inventory\Application\Query\ListLocations\ListLocationsHandler;
use App\Inventory\Application\Query\ListProducts\ListProductsHandler;
use App\Inventory\Application\Query\ListPurchaseOrders\ListPurchaseOrdersHandler;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/inventory/entries')]
final class EntryController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'inventory_entry_list', methods: ['GET'])]
    public function list(Request $request, ListEntriesHandler $handler): Response
    {
        $status     = $this->queryString($request, 'status');
        $sourceType = $this->queryString($request, 'sourceType')
            ?? $this->queryString($request, 'source_type');
        $reference  = $this->queryString($request, 'reference');

        return $this->render('inventory/entry/list.html.twig', [
            'entries'     => $handler($status, $sourceType, $reference),
            'sourceTypes' => EntrySourceType::cases(),
            'filters'     => [
                'status'     => $status,
                'sourceType' => $sourceType,
                'reference'  => $reference,
            ],
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('/new', name: 'inventory_entry_new', methods: ['GET'])]
    public function newForm(
        Request $request,
        ListProductsHandler $listProducts,
        ListLocationsHandler $listLocations,
        ListPurchaseOrdersHandler $listPurchaseOrders,
    ): Response {
        $purchaseOrderId = $this->queryString($request, 'purchaseOrderId')
            ?? $this->queryString($request, 'purchase_order_id');
        $sourceType      = $this->queryString($request, 'sourceType')
            ?? $this->queryString($request, 'source_type')
            ?? '';
        $productId       = $this->queryString($request, 'productId')
            ?? $this->queryString($request, 'product_id');
        $locationId      = $this->queryString($request, 'locationId')
            ?? $this->queryString($request, 'location_id');

        if ($sourceType === '' && $purchaseOrderId !== null) {
            $sourceType = EntrySourceType::PURCHASE_ORDER->value;
        }

        return $this->render('inventory/entry/form.html.twig', [
            'errors'          => [],
            'input'           => [
                'reference'       => '',
                'sourceType'      => $sourceType,
                'purchaseOrderId' => $purchaseOrderId,
                'originReference' => '',
                'notes'           => '',
                'totalCost'       => '',
            ],
            'sourceTypes'     => EntrySourceType::cases(),
            'products'        => $listProducts(),
            'locations'       => $listLocations(),
            'purchaseOrders'  => $listPurchaseOrders(),
            'purchaseOrderId' => $purchaseOrderId,
            'prefillProductId' => $productId,
            'prefillLocationId' => $locationId,
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'inventory_entry_create', methods: ['POST'])]
    public function create(
        Request $request,
        CreateEntryHandler $handler,
        ListProductsHandler $listProducts,
        ListLocationsHandler $listLocations,
        ListPurchaseOrdersHandler $listPurchaseOrders,
    ): Response {
        $reference       = trim((string) $request->request->get('reference', ''));
        $sourceType      = trim((string) $request->request->get('source_type', ''));
        $purchaseOrderId = $this->requestString($request, 'purchase_order_id');
        $originReference = $this->requestString($request, 'origin_reference');
        $notes           = $this->requestString($request, 'notes');
        $totalCost       = $this->requestString($request, 'total_cost');
        $productId       = $this->requestString($request, 'product_id');
        $locationId      = $this->requestString($request, 'location_id');

        $user      = $this->getUser();
        $createdBy = $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';

        $input = [
            'reference'       => $reference,
            'sourceType'      => $sourceType,
            'purchaseOrderId' => $purchaseOrderId,
            'originReference' => $originReference,
            'notes'           => $notes,
            'totalCost'       => $totalCost,
        ];

        try {
            $entryId = ($handler)(new CreateEntryCommand(
                reference:       $reference,
                sourceType:      $sourceType,
                purchaseOrderId: $purchaseOrderId,
                originReference: $originReference,
                notes:           $notes,
                totalCost:       $totalCost,
                createdBy:       $createdBy,
            ));

            $this->addFlash('success', sprintf('Entrada "%s" creada.', $reference));

            if ($productId !== null) {
                return $this->redirectToRoute('inventory_entry_show', [
                    'id'          => (string) $entryId,
                    'product_id'  => $productId,
                    'location_id' => $locationId ?? '',
                ]);
            }

            return $this->redirectToRoute('inventory_entry_show', ['id' => (string) $entryId]);
        } catch (EntryReferenceAlreadyExistsException
            | DuplicateEntrySerialException
            | SerializedStockAlreadyExistsException
            | PurchaseOrderNotReceivableException $e
        ) {
            return $this->renderEntryForm($e->getMessage(), $input, $listProducts, $listLocations, $listPurchaseOrders, $productId, $locationId, Response::HTTP_CONFLICT);
        } catch (PurchaseOrderNotFoundException | DomainException $e) {
            return $this->renderEntryForm($e->getMessage(), $input, $listProducts, $listLocations, $listPurchaseOrders, $productId, $locationId, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'inventory_entry_show', methods: ['GET'])]
    public function show(
        string $id,
        Request $request,
        FindEntryByIdHandler $findEntry,
        FindPurchaseOrderByIdHandler $findPurchaseOrder,
        ListProductsHandler $listProducts,
        ListLocationsHandler $listLocations,
        ListPurchaseOrdersHandler $listPurchaseOrders,
    ): Response {
        try {
            $data = $findEntry($id);
        } catch (EntryNotFoundException $e) {
            throw $this->createNotFoundException($e->getMessage());
        }

        $products = $listProducts();
        $poItems  = [];
        $itemPoRefMap = [];

        $purchaseOrderId = $data['entry']->purchaseOrderId;

        if ($purchaseOrderId !== null) {
            try {
                $poData = $findPurchaseOrder($purchaseOrderId);
                $poItems = $poData['items'];

                $productNames = [];
                foreach ($products as $product) {
                    $productNames[$product->id] = $product->name;
                }

                foreach ($poItems as $poItem) {
                    $itemPoRefMap[$poItem->id] = $poData['po']->reference
                        . ' — ' . ($productNames[$poItem->productId] ?? $poItem->productId);
                }
            } catch (PurchaseOrderNotFoundException) {
                $poItems = [];
            }
        }

        return $this->render('inventory/entry/show.html.twig', [
            'entry'             => $data['entry'],
            'items'             => $data['items'],
            'products'          => $products,
            'locations'         => $listLocations(),
            'purchaseOrders'    => $listPurchaseOrders(),
            'poItems'           => $poItems,
            'itemPoRefMap'      => $itemPoRefMap,
            'prefillProductId'  => $this->queryString($request, 'productId')
                ?? $this->queryString($request, 'product_id'),
            'prefillLocationId' => $this->queryString($request, 'locationId')
                ?? $this->queryString($request, 'location_id'),
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('/{id}/items', name: 'inventory_entry_add_item', methods: ['POST'])]
    public function addItem(string $id, Request $request, AddEntryItemHandler $handler): Response
    {
        $productId    = trim((string) $request->request->get('product_id', ''));
        $locationId   = trim((string) $request->request->get('location_id', ''));
        $serialNumber = $this->requestString($request, 'serial_number');
        $quantity     = (int) $request->request->get('quantity', 1);
        $poItemId     = $this->requestString($request, 'purchase_order_item_id')
            ?? $this->requestString($request, 'po_item_id');
        $unitCost     = $this->requestString($request, 'unit_cost');
        $serialNumbers = $this->parseSerialNumbers((string) $request->request->get('serial_numbers', ''));

        try {
            $itemIds = ($handler)(new AddEntryItemCommand(
                entryId:             $id,
                productId:           $productId,
                locationId:          $locationId,
                serialNumber:        $serialNumber,
                serialNumbers:       $serialNumbers,
                quantity:            $quantity,
                purchaseOrderItemId: $poItemId,
                unitCost:            $unitCost,
            ));
            $this->addFlash('success', sprintf('%d ítem(s) agregado(s) a la entrada.', count($itemIds)));
        } catch (DomainException | \RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_entry_show', [
            'id'          => $id,
            'product_id'  => $productId !== '' ? $productId : '',
            'location_id' => $locationId !== '' ? $locationId : '',
        ]);
    }

    #[IsGranted('inventory.create')]
    #[Route('/{id}/confirm', name: 'inventory_entry_confirm', methods: ['POST'])]
    public function confirm(string $id, ConfirmEntryHandler $handler): Response
    {
        try {
            ($handler)(new ConfirmEntryCommand($id));
            $this->addFlash('success', 'Entrada confirmada. El stock ha sido registrado.');
        } catch (EntryNotFoundException | DomainException | \RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_entry_show', ['id' => $id]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/remove-item/{itemId}', name: 'inventory_entry_remove_item', methods: ['POST'])]
    public function removeItem(string $id, string $itemId, DeleteEntryItemHandler $handler): Response
    {
        try {
            ($handler)(new DeleteEntryItemCommand(entryId: $id, entryItemId: $itemId));
            $this->addFlash('success', 'Ítem eliminado de la entrada.');
        } catch (DomainException | \RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_entry_show', ['id' => $id]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/update', name: 'inventory_entry_update', methods: ['POST'])]
    public function update(string $id, Request $request, UpdateEntryHandler $handler): Response
    {
        $reference       = trim((string) $request->request->get('reference', ''));
        $notes           = $this->requestString($request, 'notes');
        $originReference = $this->requestString($request, 'origin_reference');
        $totalCost       = $this->requestString($request, 'total_cost');

        try {
            ($handler)(new UpdateEntryCommand(
                entryId:         $id,
                reference:       $reference,
                notes:           $notes,
                totalCost:       $totalCost,
                originReference: $originReference,
            ));
            $this->addFlash('success', 'Entrada actualizada correctamente.');
        } catch (EntryNotFoundException | DomainException | \RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_entry_show', ['id' => $id]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/cancel', name: 'inventory_entry_cancel', methods: ['POST'])]
    public function cancel(string $id, CancelEntryHandler $handler): Response
    {
        try {
            ($handler)(new CancelEntryCommand($id));
            $this->addFlash('success', 'Entrada cancelada.');
        } catch (EntryNotFoundException | DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('inventory_entry_list');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function renderEntryForm(
        string $error,
        array $input,
        ListProductsHandler $listProducts,
        ListLocationsHandler $listLocations,
        ListPurchaseOrdersHandler $listPurchaseOrders,
        ?string $productId,
        ?string $locationId,
        int $status,
    ): Response {
        return $this->render('inventory/entry/form.html.twig', [
            'errors'            => [$error],
            'input'             => $input,
            'sourceTypes'       => EntrySourceType::cases(),
            'products'          => $listProducts(),
            'locations'         => $listLocations(),
            'purchaseOrders'    => $listPurchaseOrders(),
            'purchaseOrderId'   => $input['purchaseOrderId'] ?? null,
            'prefillProductId'  => $productId,
            'prefillLocationId' => $locationId,
        ], new Response(null, $status));
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = trim((string) $request->query->get($key, ''));

        return $value === '' ? null : $value;
    }

    private function requestString(Request $request, string $key): ?string
    {
        $value = $request->request->get($key);

        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    /** @return string[] */
    private function parseSerialNumbers(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $serials = [];

        foreach ($lines as $line) {
            $serial = trim($line);

            if ($serial !== '') {
                $serials[] = $serial;
            }
        }

        return $serials;
    }
}
