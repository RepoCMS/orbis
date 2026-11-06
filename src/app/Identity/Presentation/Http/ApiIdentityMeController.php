<?php

declare(strict_types=1);

namespace App\Identity\Presentation\Http;

use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/auth')]
final class ApiIdentityMeController extends AbstractController
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {
    }

    #[OA\Get(
        path: '/api/v1/auth/me',
        operationId: 'authMe',
        tags: ['Auth'],
        summary: 'Obtener usuario, rol y permisos del token actual',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Capacidades del usuario autenticado',
                content: new OA\JsonContent(ref: '#/components/schemas/MeResponse'),
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
        security: [['bearerAuth' => []]],
    )]
    #[Route('/me', name: 'api_auth_me', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function me(): JsonResponse
    {
        $securityUser = $this->getUser();

        if (!$securityUser instanceof SymfonySecurityUser) {
            return $this->json(['error' => 'No autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = $securityUser->getDomainUser();
        $role = $this->roleRepository->findById($user->roleId());

        return $this->json([
            'data' => [
                'id' => (string) $user->id(),
                'username' => (string) $user->username(),
                'role' => $role === null ? null : [
                    'id' => (string) $role->id(),
                    'slug' => (string) $role->slug(),
                    'name' => (string) $role->name(),
                ],
                'permissions' => $securityUser->getPermissionKeys(),
            ],
        ]);
    }
}
