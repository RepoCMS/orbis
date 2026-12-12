<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineCommand;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineHandler;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\TerminalBaselineItem;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Application\Exception\PartInstanceNotFoundException;
use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomHandler;
use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomQuery;
use App\Inventory\Application\Query\GetTerminalPartChanges\GetTerminalPartChangesHandler;
use App\Inventory\Application\Query\GetTerminalPartChanges\GetTerminalPartChangesQuery;
use App\Inventory\Application\Query\GetTerminalPartCoverage\GetTerminalPartCoverageHandler;
use App\Inventory\Application\Query\GetTerminalPartCoverage\GetTerminalPartCoverageQuery;
use App\Inventory\Application\Query\GetTerminalPartHistory\GetTerminalPartHistoryHandler;
use App\Inventory\Application\Query\GetTerminalPartHistory\GetTerminalPartHistoryQuery;
use App\Shared\Exceptions\ApplicationException;
use App\Shared\Exceptions\DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/terminals/{assignmentId}')]
final class ApiInventoryTerminalPartController extends AbstractController
{
    #[IsGranted('inventory.view')]
    #[Route('/parts', name: 'api_inventory_terminal_parts_list', methods: ['GET'])]
    public function list(
        string $assignmentId,
        GetTerminalPartHistoryHandler $handler,
    ): JsonResponse {
        return $this->json(['data' => $handler(new GetTerminalPartHistoryQuery($assignmentId))->installations]);
    }

    #[IsGranted('inventory.view')]
    #[Route('/parts/bom', name: 'api_inventory_terminal_parts_bom', methods: ['GET'])]
    public function bom(
        string $assignmentId,
        Request $request,
        GetTerminalBomHandler $handler,
    ): JsonResponse {
        return $this->json(['data' => $handler(new GetTerminalBomQuery(
            terminalAssignmentId: $assignmentId,
            modulePath: $request->query->get('modulePath'),
            positionCode: $request->query->get('positionCode'),
            asOf: $request->query->get('asOf'),
        ))]);
    }

    #[IsGranted('inventory.view')]
    #[Route('/part-changes', name: 'api_inventory_terminal_parts_changes', methods: ['GET'])]
    public function changes(
        string $assignmentId,
        Request $request,
        GetTerminalPartChangesHandler $handler,
    ): JsonResponse {
        return $this->json(['data' => $handler(new GetTerminalPartChangesQuery(
            terminalAssignmentId: $assignmentId,
            from: $request->query->get('from'),
            to: $request->query->get('to'),
            partInstanceId: $request->query->get('partInstanceId'),
            modulePath: $request->query->get('modulePath'),
        ))]);
    }

    #[IsGranted('inventory.view')]
    #[Route('/part-coverage', name: 'api_inventory_terminal_parts_coverage', methods: ['GET'])]
    public function coverage(
        string $assignmentId,
        Request $request,
        GetTerminalPartCoverageHandler $handler,
    ): JsonResponse {
        return $this->json(['data' => $handler(new GetTerminalPartCoverageQuery(
            terminalAssignmentId: $assignmentId,
            asOf: $request->query->get('asOf'),
        ))]);
    }

    #[IsGranted('inventory.update')]
    #[Route('/part-baseline', name: 'api_inventory_terminal_parts_baseline', methods: ['POST'])]
    public function baseline(
        string $assignmentId,
        Request $request,
        RegisterTerminalPartBaselineHandler $handler,
    ): JsonResponse {
        $payload = $request->toArray();
        $items = [];

        foreach ((array) ($payload['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $items[] = new TerminalBaselineItem(
                partInstanceId: isset($item['partInstanceId']) ? (string) $item['partInstanceId'] : null,
                partNumberSnapshot: isset($item['partNumberSnapshot']) ? (string) $item['partNumberSnapshot'] : null,
                partSerialSnapshot: isset($item['partSerialSnapshot']) ? (string) $item['partSerialSnapshot'] : null,
                modulePath: (string) ($item['modulePath'] ?? ''),
                positionCode: isset($item['positionCode']) ? (string) $item['positionCode'] : null,
                source: isset($item['source']) ? (string) $item['source'] : null,
                status: isset($item['status']) ? (string) $item['status'] : null,
                moduleNodeId: isset($item['moduleNodeId']) ? (string) $item['moduleNodeId'] : null,
                installedAt: isset($item['installedAt']) ? (string) $item['installedAt'] : null,
            );
        }

        try {
            $ids = $handler(new RegisterTerminalPartBaselineCommand(
                terminalAssignmentId: $assignmentId,
                actorId: $this->userId(),
                items: $items,
            ));

            return $this->json(
                ['data' => ['installationIds' => array_map(static fn ($id) => (string) $id, $ids)]],
                Response::HTTP_CREATED,
            );
        } catch (PartInstanceNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (PartInstallationConflictException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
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
