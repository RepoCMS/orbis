<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\InstallPart\InstallPartCommand;
use App\Inventory\Application\Command\InstallPart\InstallPartHandler;
use App\Inventory\Application\Command\OverrideRepairLimit\OverrideRepairLimitCommand;
use App\Inventory\Application\Command\OverrideRepairLimit\OverrideRepairLimitHandler;
use App\Inventory\Application\Command\RegisterPartInstance\RegisterPartInstanceCommand;
use App\Inventory\Application\Command\RegisterPartInstance\RegisterPartInstanceHandler;
use App\Inventory\Application\Command\RegisterPartReturn\RegisterPartReturnCommand;
use App\Inventory\Application\Command\RegisterPartReturn\RegisterPartReturnHandler;
use App\Inventory\Application\Command\RemovePart\RemovePartCommand;
use App\Inventory\Application\Command\RemovePart\RemovePartHandler;
use App\Inventory\Application\Command\ScrapPart\ScrapPartCommand;
use App\Inventory\Application\Command\ScrapPart\ScrapPartHandler;
use App\Inventory\Application\Command\SendPartToLab\SendPartToLabCommand;
use App\Inventory\Application\Command\SendPartToLab\SendPartToLabHandler;
use App\Inventory\Application\Command\TransformPart\TransformPartCommand;
use App\Inventory\Application\Command\TransformPart\TransformPartHandler;
use App\Inventory\Application\Exception\DuplicatePartSerialException;
use App\Inventory\Application\Exception\DuplicateSourceStockException;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Application\Exception\PartInstallationNotFoundException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Exception\PartNumberRevisionNotFoundException;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\GetPartAlternatives\GetPartAlternativesHandler;
use App\Inventory\Application\Query\GetPartAlternatives\GetPartAlternativesQuery;
use App\Inventory\Application\Query\GetPartInstallationHistory\GetPartInstallationHistoryHandler;
use App\Inventory\Application\Query\GetPartInstallationHistory\GetPartInstallationHistoryQuery;
use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleHandler;
use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleQuery;
use App\Inventory\Application\Query\GetPartRepairHistory\GetPartRepairHistoryHandler;
use App\Inventory\Application\Query\GetPartRepairHistory\GetPartRepairHistoryQuery;
use App\Inventory\Application\Query\GetPartsDueForReplacement\GetPartsDueForReplacementHandler;
use App\Inventory\Application\Query\GetPartsDueForReplacement\GetPartsDueForReplacementQuery;
use App\Inventory\Application\Query\GetPartTraceability\GetPartTraceabilityHandler;
use App\Inventory\Application\Query\GetPartTraceability\GetPartTraceabilityQuery;
use App\Inventory\Application\Query\GetRepairLimitStatus\GetRepairLimitStatusHandler;
use App\Inventory\Application\Query\GetRepairLimitStatus\GetRepairLimitStatusQuery;
use App\Inventory\Domain\Repositories\TransformationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\TransformationIdValueObject;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/parts')]
final class ApiInventoryPartController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('/due-for-replacement', name: 'api_inventory_parts_due_for_replacement', methods: ['GET'])]
    public function dueForReplacement(
        Request $request,
        GetPartsDueForReplacementHandler $handler,
    ): JsonResponse {
        $limit = (int) $request->query->get('limit', 100);
        $minFieldDays = $request->query->get('minFieldDays');

        try {
            return $this->json(['data' => $handler(new GetPartsDueForReplacementQuery(
                limit: $limit,
                minFieldDays: $minFieldDays !== null ? (int) $minFieldDays : null,
                asOf: $request->query->get('asOf'),
            ))]);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.create')]
    #[Route('', name: 'api_inventory_parts_register', methods: ['POST'])]
    public function register(
        Request $request,
        RegisterPartInstanceHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $id = $handler(new RegisterPartInstanceCommand(
                productId:              trim((string) ($payload['productId'] ?? '')),
                serial:                 trim((string) ($payload['serial'] ?? '')),
                revisionId:             trim((string) ($payload['revisionId'] ?? '')),
                conditionInternal:      trim((string) ($payload['conditionInternal'] ?? '')),
                conditionCommercial:    trim((string) ($payload['conditionCommercial'] ?? '')),
                sourceSerializedStockId: isset($payload['sourceSerializedStockId']) ? trim((string) $payload['sourceSerializedStockId']) : null,
                currentLocationId:      isset($payload['currentLocationId']) ? trim((string) $payload['currentLocationId']) : null,
                sourcePartInstanceId:   isset($payload['sourcePartInstanceId']) ? trim((string) $payload['sourcePartInstanceId']) : null,
                actorId:                $this->userId(),
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}', name: 'api_inventory_parts_show', methods: ['GET'])]
    public function show(
        string $id,
        Request $request,
        GetPartLifecycleHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetPartLifecycleQuery(
                partInstanceId: $id,
                commercialOnly: $request->query->getBoolean('commercialOnly'),
            ))]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}/installations', name: 'api_inventory_parts_installations', methods: ['GET'])]
    public function installations(
        string $id,
        GetPartInstallationHistoryHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetPartInstallationHistoryQuery($id))->installations]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}/alternatives', name: 'api_inventory_parts_alternatives', methods: ['GET'])]
    public function alternatives(
        string $id,
        GetPartAlternativesHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetPartAlternativesQuery($id))]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}/repairs', name: 'api_inventory_parts_repairs', methods: ['GET'])]
    public function repairs(
        string $id,
        GetPartRepairHistoryHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetPartRepairHistoryQuery($id))]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}/traceability', name: 'api_inventory_parts_traceability', methods: ['GET'])]
    public function traceability(
        string $id,
        GetPartTraceabilityHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetPartTraceabilityQuery($id))]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('/{id}/repair-limit', name: 'api_inventory_parts_repair_limit', methods: ['GET'])]
    public function repairLimit(
        string $id,
        GetRepairLimitStatusHandler $handler,
    ): JsonResponse {
        try {
            return $this->json(['data' => $handler(new GetRepairLimitStatusQuery($id))]);
        } catch (PartInstanceNotFoundException) {
            return $this->json(['error' => 'Parte no encontrada.'], Response::HTTP_NOT_FOUND);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/install', name: 'api_inventory_parts_install', methods: ['POST'])]
    public function install(
        string $id,
        Request $request,
        InstallPartHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $installationId = $handler(new InstallPartCommand(
                partInstanceId:       $id,
                terminalAssignmentId: trim((string) ($payload['terminalAssignmentId'] ?? '')),
                moduleNodeId:         isset($payload['moduleNodeId']) ? trim((string) $payload['moduleNodeId']) : null,
                modulePath:           trim((string) ($payload['modulePath'] ?? '')),
                positionCode:         isset($payload['positionCode']) ? trim((string) $payload['positionCode']) : null,
                source:               trim((string) ($payload['source'] ?? '')),
                ticketId:             isset($payload['ticketId']) ? trim((string) $payload['ticketId']) : null,
                installedBy:          $this->userId(),
                installedAt:          isset($payload['installedAt']) ? trim((string) $payload['installedAt']) : null,
                partNumberSnapshot:   isset($payload['partNumberSnapshot']) ? trim((string) $payload['partNumberSnapshot']) : null,
                partSerialSnapshot:   isset($payload['partSerialSnapshot']) ? trim((string) $payload['partSerialSnapshot']) : null,
                evidenceIds:          $this->evidenceIds($payload),
            ));

            return $this->json(['data' => ['installationId' => (string) $installationId]], Response::HTTP_CREATED);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/remove', name: 'api_inventory_parts_remove', methods: ['POST'])]
    public function remove(
        string $id,
        Request $request,
        RemovePartHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $handler(new RemovePartCommand(
                partInstanceId: $id,
                installationId: isset($payload['installationId']) ? trim((string) $payload['installationId']) : null,
                removedBy:      $this->userId(),
                removedAt:      isset($payload['removedAt']) ? trim((string) $payload['removedAt']) : null,
                removalReason:  trim((string) ($payload['reason'] ?? '')),
                ticketId:       isset($payload['ticketId']) ? trim((string) $payload['ticketId']) : null,
                evidenceIds:    $this->evidenceIds($payload),
            ));

            return $this->json(['data' => ['status' => 'removed']]);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/return', name: 'api_inventory_parts_return', methods: ['POST'])]
    public function returnPart(
        string $id,
        Request $request,
        RegisterPartReturnHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $returnId = $handler(new RegisterPartReturnCommand(
                partInstanceId:        $id,
                ticketId:              isset($payload['ticketId']) ? trim((string) $payload['ticketId']) : null,
                terminalAssignmentId:  isset($payload['terminalAssignmentId']) ? trim((string) $payload['terminalAssignmentId']) : null,
                reason:                trim((string) ($payload['reason'] ?? '')),
                diagnosis:             isset($payload['diagnosis']) ? trim((string) $payload['diagnosis']) : null,
                receivedBy:            $this->userId(),
                receivedAt:            isset($payload['receivedAt']) ? trim((string) $payload['receivedAt']) : null,
                destination:           trim((string) ($payload['destination'] ?? '')),
                destinationLocationId: isset($payload['destinationLocationId']) ? trim((string) $payload['destinationLocationId']) : null,
                evidenceIds:           $this->evidenceIds($payload),
            ));

            return $this->json(['data' => ['returnId' => (string) $returnId]], Response::HTTP_CREATED);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/send-to-lab', name: 'api_inventory_parts_send_to_lab', methods: ['POST'])]
    public function sendToLab(
        string $id,
        Request $request,
        SendPartToLabHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $repairId = $handler(new SendPartToLabCommand(
                partInstanceId:  $id,
                serializedStockId: null,
                laboratoryId:    trim((string) ($payload['laboratoryId'] ?? '')),
                assignedById:    $this->userId(),
                priority:        isset($payload['priority']) ? trim((string) $payload['priority']) : null,
                notes:           isset($payload['notes']) ? trim((string) $payload['notes']) : null,
            ));

            return $this->json(['data' => ['repairId' => (string) $repairId]], Response::HTTP_CREATED);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/transform', name: 'api_inventory_parts_transform', methods: ['POST'])]
    public function transform(
        string $id,
        Request $request,
        TransformPartHandler $handler,
        TransformationRepositoryInterface $transformationRepository,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $transformationId = $handler(new TransformPartCommand(
                sourcePartInstanceId: $id,
                serializedStockId:    null,
                laboratoryId:         trim((string) ($payload['laboratoryId'] ?? '')),
                newProductId:         isset($payload['newProductId']) ? trim((string) $payload['newProductId']) : null,
                newSerialNumber:      trim((string) ($payload['newSerialNumber'] ?? '')),
                reason:               trim((string) ($payload['reason'] ?? '')),
                performedById:        $this->userId(),
                evidenceIds:          $this->evidenceIds($payload),
                approvedBy:           isset($payload['approvedBy']) ? trim((string) $payload['approvedBy']) : null,
            ));

            $transformation = $transformationRepository->findById(
                new TransformationIdValueObject((string) $transformationId),
            );

            return $this->json([
                'data' => [
                    'transformationId'    => (string) $transformationId,
                    'targetPartInstanceId' => $transformation?->targetPartInstanceId() !== null
                        ? (string) $transformation->targetPartInstanceId()
                        : null,
                ],
            ], Response::HTTP_CREATED);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.update')]
    #[Route('/{id}/scrap', name: 'api_inventory_parts_scrap', methods: ['POST'])]
    public function scrap(
        string $id,
        Request $request,
        ScrapPartHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $handler(new ScrapPartCommand(
                partInstanceId: $id,
                disposition:    trim((string) ($payload['disposition'] ?? '')),
                reason:         trim((string) ($payload['reason'] ?? '')),
                actorId:        $this->userId(),
                evidenceIds:    $this->evidenceIds($payload),
            ));

            return $this->json(['data' => ['status' => trim((string) ($payload['disposition'] ?? ''))]]);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    #[IsGranted('inventory.manage')]
    #[Route('/{id}/override-repair-limit', name: 'api_inventory_parts_override_repair_limit', methods: ['POST'])]
    public function overrideRepairLimit(
        string $id,
        Request $request,
        OverrideRepairLimitHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $handler(new OverrideRepairLimitCommand(
                partInstanceId: $id,
                reason:         trim((string) ($payload['reason'] ?? '')),
                actorId:        $this->userId(),
            ));

            return $this->json(['data' => ['authorized' => true]]);
        } catch (ApplicationException | DomainException $e) {
            return $this->errorResponse($e);
        }
    }

    private function errorResponse(ApplicationException|DomainException $e): JsonResponse
    {
        $status = match (true) {
            $e instanceof PartInstanceNotFoundException,
            $e instanceof PartInstallationNotFoundException,
            $e instanceof PartNumberRevisionNotFoundException,
            $e instanceof ProductNotFoundException => Response::HTTP_NOT_FOUND,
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

    /** @param array<string, mixed> $payload */
    private function evidenceIds(array $payload): array
    {
        return array_values(array_map('strval', (array) ($payload['evidenceIds'] ?? [])));
    }
}
