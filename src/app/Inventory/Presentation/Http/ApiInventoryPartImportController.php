<?php

declare(strict_types=1);

namespace App\Inventory\Presentation\Http;

use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Application\Command\ImportTerminalParts\ImportTerminalPartsCommand;
use App\Inventory\Application\Command\ImportTerminalParts\ImportTerminalPartsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/inventory/import')]
final class ApiInventoryPartImportController extends AbstractController
{
    #[IsGranted('inventory.import')]
    #[Route('/terminal-parts', name: 'api_inventory_import_terminal_parts', methods: ['POST'])]
    public function importTerminalParts(Request $request, ImportTerminalPartsHandler $handler): JsonResponse
    {
        $file = $request->files->get('file');
        $filePath = $file?->getPathname();

        if ($filePath === null) {
            $payload = $request->toArray();
            $filePath = isset($payload['filePath']) ? (string) $payload['filePath'] : '';
            $dryRun = (bool) ($payload['dryRun'] ?? false);
        } else {
            $dryRun = (bool) $request->request->get('dryRun', false);
        }

        if ($filePath === '') {
            return $this->json(['error' => 'Se requiere un archivo o filePath.'], 422);
        }

        $result = $handler(new ImportTerminalPartsCommand(
            filePath: $filePath,
            actorId: $this->userId(),
            dryRun: $dryRun,
        ));

        return $this->json(['data' => [
            'imported' => $result->imported,
            'errors' => $result->errors,
            'skipped' => $result->skipped,
            'errorDetail' => $result->errorDetail,
        ]]);
    }

    private function userId(): string
    {
        $user = $this->getUser();

        return $user instanceof SymfonySecurityUser ? (string) $user->getDomainUser()->id() : '';
    }
}
