<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\RegisterPartRevision\RegisterPartRevisionCommand;
use App\Inventory\Application\Command\RegisterPartRevision\RegisterPartRevisionHandler;
use App\Inventory\Application\Command\SupersedePartNumber\SupersedePartNumberCommand;
use App\Inventory\Application\Command\SupersedePartNumber\SupersedePartNumberHandler;
use App\Inventory\Application\Exception\ProductNotFoundException;
use App\Inventory\Application\Query\GetPartNumberHistory\GetPartNumberHistoryHandler;
use App\Inventory\Application\Query\GetPartNumberHistory\GetPartNumberHistoryQuery;
use App\Inventory\Domain\Enums\PartNumberStatus;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/products/{productId}/part-revisions')]
final class ApiInventoryPartNumberController extends AbstractController
{
    #[IsGranted('inventory.manage')]
    #[Route('', name: 'api_inventory_part_revisions_register', methods: ['POST'])]
    public function register(
        string $productId,
        Request $request,
        RegisterPartRevisionHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $id = $handler(new RegisterPartRevisionCommand(
                productId:     $productId,
                partNumber:    trim((string) ($payload['partNumber'] ?? '')),
                revision:      trim((string) ($payload['revision'] ?? '')),
                source:        trim((string) ($payload['source'] ?? '')),
                sourceVersion: isset($payload['sourceVersion']) ? trim((string) $payload['sourceVersion']) : null,
                effectiveFrom: trim((string) ($payload['effectiveFrom'] ?? '')),
                effectiveTo:   isset($payload['effectiveTo']) ? trim((string) $payload['effectiveTo']) : null,
                notes:         isset($payload['notes']) ? trim((string) $payload['notes']) : null,
                actorId:       $this->userId(),
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.manage')]
    #[Route('/supersede', name: 'api_inventory_part_revisions_supersede', methods: ['POST'])]
    public function supersede(
        string $productId,
        Request $request,
        SupersedePartNumberHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();

        try {
            $id = $handler(new SupersedePartNumberCommand(
                productId:     $productId,
                newPartNumber: trim((string) ($payload['newPartNumber'] ?? '')),
                newRevision:   trim((string) ($payload['newRevision'] ?? '')),
                source:        trim((string) ($payload['source'] ?? '')),
                sourceVersion: isset($payload['sourceVersion']) ? trim((string) $payload['sourceVersion']) : null,
                effectiveFrom: trim((string) ($payload['effectiveFrom'] ?? '')),
                reason:        trim((string) ($payload['reason'] ?? '')),
                actorId:       $this->userId(),
            ));

            return $this->json(['data' => ['id' => (string) $id]], Response::HTTP_CREATED);
        } catch (ProductNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ApplicationException | DomainException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[IsGranted('inventory.view')]
    #[Route('', name: 'api_inventory_part_revisions_list', methods: ['GET'])]
    public function list(
        string $productId,
        Request $request,
        GetPartNumberHistoryHandler $handler,
    ): JsonResponse {
        $includeSuperseded = filter_var($request->query->get('includeSuperseded', false), FILTER_VALIDATE_BOOLEAN);
        $history = $handler(new GetPartNumberHistoryQuery($productId));

        $revisions = $includeSuperseded
            ? $history->revisions
            : array_values(array_filter(
                $history->revisions,
                static fn ($revision) => $revision->status === PartNumberStatus::ACTIVE->value,
            ));

        return $this->json(['data' => $revisions]);
    }

    private function userId(): string
    {
        $user = $this->getUser();

        return $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';
    }
}
