<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\AttachEvidence\AttachEvidenceCommand;
use App\Inventory\Application\Command\AttachEvidence\AttachEvidenceHandler;
use App\Inventory\Application\Command\CompleteRepair\CompleteRepairCommand;
use App\Inventory\Application\Command\CompleteRepair\CompleteRepairHandler;
use App\Inventory\Application\Command\MarkRepairUnrepairable\MarkRepairUnrepairableCommand;
use App\Inventory\Application\Command\MarkRepairUnrepairable\MarkRepairUnrepairableHandler;
use App\Inventory\Application\Command\RegisterConsumable\RegisterConsumableCommand;
use App\Inventory\Application\Command\RegisterConsumable\RegisterConsumableHandler;
use App\Inventory\Application\Command\RegisterEmergencyPartUsage\RegisterEmergencyPartUsageCommand;
use App\Inventory\Application\Command\RegisterEmergencyPartUsage\RegisterEmergencyPartUsageHandler;
use App\Inventory\Application\Command\RemoveConsumable\RemoveConsumableCommand;
use App\Inventory\Application\Command\RemoveConsumable\RemoveConsumableHandler;
use App\Inventory\Application\Command\RemoveEvidence\RemoveEvidenceCommand;
use App\Inventory\Application\Command\RemoveEvidence\RemoveEvidenceHandler;
use App\Inventory\Application\Command\SendPartToLab\SendPartToLabCommand;
use App\Inventory\Application\Command\SendPartToLab\SendPartToLabHandler;
use App\Inventory\Application\Command\StartRepair\StartRepairCommand;
use App\Inventory\Application\Command\StartRepair\StartRepairHandler;
use App\Inventory\Application\Exception\ConsumableNotFoundException;
use App\Inventory\Application\Exception\DuplicatePartSerialException;
use App\Inventory\Application\Exception\DuplicateSourceStockException;
use App\Inventory\Application\Exception\LocationNotFoundException;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Application\Exception\PartInstallationNotFoundException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Exception\RepairEvidenceNotFoundException;
use App\Inventory\Application\Exception\RepairNotFoundException;
use App\Inventory\Application\Query\FindRepairById\FindRepairByIdHandler;
use App\Inventory\Application\Query\GetSuggestedPartsForRepair\GetSuggestedPartsForRepairHandler;
use App\Inventory\Application\Query\GetSuggestedPartsForRepair\GetSuggestedPartsForRepairQuery;
use App\Inventory\Application\Query\ListRepairConsumables\ListRepairConsumablesHandler;
use App\Inventory\Application\Query\ListRepairConsumables\ListRepairConsumablesQuery;
use App\Inventory\Application\Query\ListRepairEvidences\ListRepairEvidencesHandler;
use App\Inventory\Application\Query\ListRepairEvidences\ListRepairEvidencesQuery;
use App\Inventory\Application\Query\ListRepairs\ListRepairsHandler;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/repairs')]
final class ApiInventoryRepairController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('', name: 'api_inventory_repairs_list', methods: ['GET'])]
    public function list(
        Request $request,
        ListRepairsHandler $handler,
    ): JsonResponse {
        $status            = $request->query->get('status');
        $serializedStockId = $request->query->get('serializedStockId');
        $partInstanceId    = $request->query->get('partInstanceId');
        $laboratoryId      = $request->query->get('laboratoryId');

        $repairs = $handler($status !== null ? (string) $status : null);

        if ($serializedStockId !== null) {
            $repairs = array_values(array_filter(
                $repairs,
                static fn ($r) => $r->serializedStockId === $serializedStockId,
            ));
        }

        if ($partInstanceId !== null) {
            $repairs = array_values(array_filter(
                $repairs,
                static fn ($r) => $r->partInstanceId === $partInstanceId,
            ));
        }

        if ($laboratoryId !== null) {
            $repairs = array_values(array_filter(
                $repairs,
                static fn ($r) => $r->laboratoryId === $laboratoryId,
            ));
        }

        return $this->json(['data' => $repairs]);
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'api_inventory_repairs_assign', methods: ['POST'])]
    public function assign(
        Request $request,
        SendPartToLabHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $repairId = $handler(new SendPartToLabCommand(
                partInstanceId: null,
                serializedStockId: trim((string) ($payload['serializedStockId'] ?? '')),
                laboratoryId: trim((string) ($payload['locationId'] ?? '')),
                assignedById: trim((string) ($payload['assignedById'] ?? '')) ?: $this->userId(),
                priority: isset($payload['priority']) ? trim((string) $payload['priority']) : null,
                notes: isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(
                ['data' => [
                    'serializedStockId' => trim((string) ($payload['serializedStockId'] ?? '')),
                    'repairId' => (string) $repairId,
                ]],
                Response::HTTP_CREATED,
            );
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'api_inventory_repairs_show', methods: ['GET'])]
    public function show(
        string $id,
        FindRepairByIdHandler $handler,
    ): JsonResponse {
        try {
            $repair = $handler($id);

            return $this->json(['data' => $repair]);
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/start', name: 'api_inventory_repairs_start', methods: ['POST'])]
    public function start(
        string $id,
        Request $request,
        StartRepairHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            ($handler)(new StartRepairCommand(
                id:            $id,
                technicianId:  trim((string) ($payload['technicianId'] ?? '')),
            ));

            return $this->json(['data' => ['id' => $id, 'status' => 'IN_PROGRESS']]);
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/complete', name: 'api_inventory_repairs_complete', methods: ['POST'])]
    public function complete(
        string $id,
        Request $request,
        CompleteRepairHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            ($handler)(new CompleteRepairCommand(
                id:               $id,
                completionNotes:  isset($payload['completionNotes']) ? trim((string) $payload['completionNotes']) : null,
                diagnosis:        isset($payload['diagnosis']) ? trim((string) $payload['diagnosis']) : null,
                actions:          isset($payload['actions']) ? trim((string) $payload['actions']) : null,
                tests:            isset($payload['tests']) ? trim((string) $payload['tests']) : null,
                result:           isset($payload['result']) ? trim((string) $payload['result']) : 'repaired',
                cost:             isset($payload['cost']) ? trim((string) $payload['cost']) : null,
                approvedBy:       isset($payload['approvedBy']) ? trim((string) $payload['approvedBy']) : null,
                evidenceIds:      array_values(array_map('strval', (array) ($payload['evidenceIds'] ?? []))),
                actorId:          $this->userId(),
            ));

            return $this->json(['data' => ['id' => $id, 'status' => 'COMPLETED']]);
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/mark-unrepairable', name: 'api_inventory_repairs_mark_unrepairable', methods: ['POST'])]
    public function markUnrepairable(
        string $id,
        Request $request,
        MarkRepairUnrepairableHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            ($handler)(new MarkRepairUnrepairableCommand(
                id:    $id,
                notes: isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(['data' => ['id' => $id, 'status' => 'UNREPAIRABLE']]);
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ─── Evidence ─────────────────────────────────────────────────────────

    #[IsGranted('inventory.update')]
    #[Route('/{repairId}/evidence', name: 'api_inventory_repairs_evidence_upload', methods: ['POST'])]
    public function uploadEvidence(
        string $repairId,
        Request $request,
        AttachEvidenceHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $evidenceId = ($handler)(new AttachEvidenceCommand(
                repairId:   $repairId,
                filePath:   trim((string) ($payload['filePath'] ?? '')),
                type:       trim((string) ($payload['type'] ?? '')),
                uploadedBy: trim((string) ($payload['uploadedBy'] ?? '')),
                notes:     isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(
                ['data' => ['id' => $evidenceId]],
                Response::HTTP_CREATED,
            );
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{repairId}/evidence', name: 'api_inventory_repairs_evidence_list', methods: ['GET'])]
    public function listEvidence(
        string $repairId,
        ListRepairEvidencesHandler $handler,
    ): JsonResponse {
        $evidences = ($handler)(new ListRepairEvidencesQuery(
            repairId: $repairId,
        ));

        return $this->json(['data' => $evidences]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{repairId}/evidence/{evidenceId}', name: 'api_inventory_repairs_evidence_delete', methods: ['DELETE'])]
    public function deleteEvidence(
        string $repairId,
        string $evidenceId,
        RemoveEvidenceHandler $handler,
    ): JsonResponse {
        try {
            ($handler)(new RemoveEvidenceCommand(
                repairId:   $repairId,
                evidenceId: $evidenceId,
            ));

            return $this->json(['data' => ['id' => $evidenceId, 'deleted' => true]]);
        } catch (RepairEvidenceNotFoundException) {
            return $this->json(['error' => 'Evidencia no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ─── Consumables ──────────────────────────────────────────────────────

    #[IsGranted('inventory.update')]
    #[Route('/{repairId}/consumables', name: 'api_inventory_repairs_consumables_register', methods: ['POST'])]
    public function registerConsumable(
        string $repairId,
        Request $request,
        RegisterConsumableHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $consumableId = ($handler)(new RegisterConsumableCommand(
                repairId:    $repairId,
                productId:   trim((string) ($payload['productId'] ?? '')),
                productCode: trim((string) ($payload['productCode'] ?? '')),
                productName: trim((string) ($payload['productName'] ?? '')),
                quantity:    (int) ($payload['quantity'] ?? 0),
                unitCost:   isset($payload['unitCost']) ? (float) $payload['unitCost'] : null,
                notes:      isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(
                ['data' => ['id' => $consumableId]],
                Response::HTTP_CREATED,
            );
        } catch (RepairNotFoundException) {
            return $this->json(['error' => 'Reparación no encontrada.'], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{repairId}/suggested-parts', name: 'api_inventory_repairs_suggested_parts', methods: ['GET'])]
    public function suggestedParts(
        string $repairId,
        Request $request,
        GetSuggestedPartsForRepairHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetSuggestedPartsForRepairQuery(
                repairId: $repairId,
                diagnosisCode: $request->query->get('diagnosisCode') !== null
                    ? (string) $request->query->get('diagnosisCode')
                    : null,
                moduleType: $request->query->get('moduleType') !== null
                    ? (string) $request->query->get('moduleType')
                    : null,
            ))]);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{repairId}/consumables', name: 'api_inventory_repairs_consumables_list', methods: ['GET'])]
    public function listConsumables(
        string $repairId,
        ListRepairConsumablesHandler $handler,
    ): JsonResponse {
        $consumables = ($handler)(new ListRepairConsumablesQuery(
            repairId: $repairId,
        ));

        return $this->json(['data' => $consumables]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/{repairId}/consumables/{consumableId}', name: 'api_inventory_repairs_consumables_delete', methods: ['DELETE'])]
    public function deleteConsumable(
        string $repairId,
        string $consumableId,
        RemoveConsumableHandler $handler,
    ): JsonResponse {
        try {
            ($handler)(new RemoveConsumableCommand(
                repairId:     $repairId,
                consumableId: $consumableId,
            ));

            return $this->json(['data' => ['id' => $consumableId, 'deleted' => true]]);
        } catch (ConsumableNotFoundException) {
            return $this->json(['error' => 'Consumible no encontrado.'], Response::HTTP_NOT_FOUND);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ─── Emergency Part Usage ─────────────────────────────────────────────

    #[IsGranted('inventory.update')]
    #[Route('/emergency-part-usage', name: 'api_inventory_repairs_emergency_part_usage', methods: ['POST'])]
    public function registerEmergencyPartUsage(
        Request $request,
        RegisterEmergencyPartUsageHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            ($handler)(new RegisterEmergencyPartUsageCommand(
                productCode:  trim((string) ($payload['productCode'] ?? '')),
                employeeId:   trim((string) ($payload['employeeId'] ?? '')),
                serialNumber: trim((string) ($payload['serialNumber'] ?? '')),
                changedBy:    trim((string) ($payload['changedBy'] ?? '')),
                notes:       isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(['data' => ['status' => 'registered']], Response::HTTP_CREATED);
        } catch (\InvalidArgumentException | \LogicException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function errorResponse(ApplicationException|DomainException $e): JsonResponse
    {
        $status = match (true) {
            $e instanceof PartInstanceNotFoundException,
            $e instanceof PartInstallationNotFoundException,
            $e instanceof PartNumberRevisionNotFoundException,
            $e instanceof ProductNotFoundException,
            $e instanceof LocationNotFoundException => Response::HTTP_NOT_FOUND,
            $e instanceof DuplicatePartSerialException,
            $e instanceof DuplicateSourceStockException,
            $e instanceof PartInstallationConflictException => Response::HTTP_CONFLICT,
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
