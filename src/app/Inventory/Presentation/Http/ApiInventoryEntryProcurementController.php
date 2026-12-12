<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Inventory\Application\Command\RegisterEntryProcurement\RegisterEntryProcurementCommand;
use App\Inventory\Application\Command\RegisterEntryProcurement\RegisterEntryProcurementHandler;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Application\Query\Response\EntryProcurementResponse;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Shared\Exceptions\DomainException;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/entries')]
final class ApiInventoryEntryProcurementController extends AbstractController
{
    #[IsGranted('inventory.create')]
    #[Route('/{id}/procurement', name: 'api_inventory_entries_procurement_upsert', methods: ['PUT'])]
    public function upsert(
        string $id,
        Request $request,
        RegisterEntryProcurementHandler $handler,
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

        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'USD')));
        $exchangeRate = trim((string) ($payload['exchangeRate'] ?? ($currency === 'USD' ? '1' : '')));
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
            $procurement = ($handler)(new RegisterEntryProcurementCommand(
                entryId: $id,
                supplierInvoice: $this->payloadString($payload, 'supplierInvoice'),
                packingList: $this->payloadString($payload, 'packingList'),
                currency: $currency,
                exchangeRate: $exchangeRate,
                receivedAt: $receivedAt,
                receivedBy: $this->payloadString($payload, 'receivedBy'),
                evidenceIds: $evidenceIds,
                notes: $this->payloadString($payload, 'notes'),
            ));

            return $this->json(['data' => EntryProcurementResponse::fromEntity($procurement)]);
        } catch (EntryNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (EntryAlreadyConfirmedException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        } catch (DomainException | \InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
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
