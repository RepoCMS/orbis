<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Presentation\Http;

use App\Identity\Application\Command\RevokeRefreshToken\RevokeRefreshTokenHandler;
use App\Identity\Domain\Entities\RefreshToken;
use App\Identity\Domain\Repositories\RefreshTokenRepositoryInterface;
use App\Identity\Domain\Repositories\UserMfaConfigRepositoryInterface;
use App\Identity\Domain\ValueObjects\RefreshTokenIdValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Identity\Infrastructure\Security\TotpService;
use App\Identity\Presentation\Http\ApiIdentityAuthController;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApiIdentityAuthControllerTest extends TestCase
{
    private const USER_ID = '01ARZ3NDEKTSV4RRFFQ69G5FAV';
    private const TOKEN_ID = '01ARZ3NDEKTSV4RRFFQ69G5FA1';

    public function testLogoutRevokesProvidedRefreshToken(): void
    {
        $plainToken = bin2hex(random_bytes(32));
        $refreshToken = $this->makeRefreshToken($plainToken);

        $repository = $this->createMock(RefreshTokenRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByHash')
            ->with(hash('sha256', $plainToken))
            ->willReturn($refreshToken);
        $repository->expects($this->once())
            ->method('save')
            ->with($refreshToken);

        $controller = $this->makeController($repository);
        $request = new Request(content: json_encode([
            'refresh_token' => $plainToken,
        ]));

        /** @var JsonResponse $response */
        $response = $controller->logout($request);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($refreshToken->revokedAt());
    }

    public function testLogoutRevokesRefreshTokenFromCookie(): void
    {
        $plainToken = bin2hex(random_bytes(32));
        $refreshToken = $this->makeRefreshToken($plainToken);

        $repository = $this->createMock(RefreshTokenRepositoryInterface::class);
        $repository->expects($this->once())
            ->method('findByHash')
            ->with(hash('sha256', $plainToken))
            ->willReturn($refreshToken);

        $controller = $this->makeController($repository);
        $request = new Request(cookies: ['orbis_refresh' => $plainToken]);

        /** @var JsonResponse $response */
        $response = $controller->logout($request);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNotNull($refreshToken->revokedAt());
    }

    public function testLogoutReturnsBadRequestWithoutRefreshToken(): void
    {
        $repository = $this->createMock(RefreshTokenRepositoryInterface::class);
        $repository->expects($this->never())->method('findByHash');

        $controller = $this->makeController($repository);
        $request = new Request(content: json_encode([]));

        /** @var JsonResponse $response */
        $response = $controller->logout($request);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());

        $data = json_decode((string) $response->getContent(), true);
        self::assertArrayHasKey('error', $data);
    }

    public function testLogoutIsIdempotentWhenTokenDoesNotExist(): void
    {
        $repository = $this->createMock(RefreshTokenRepositoryInterface::class);
        $repository->method('findByHash')->willReturn(null);
        $repository->expects($this->never())->method('save');

        $controller = $this->makeController($repository);
        $request = new Request(content: json_encode([
            'refresh_token' => bin2hex(random_bytes(32)),
        ]));

        /** @var JsonResponse $response */
        $response = $controller->logout($request);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    private function makeRefreshToken(string $plainToken): RefreshToken
    {
        return RefreshToken::create(
            RefreshTokenIdValueObject::fromString(self::TOKEN_ID),
            new UserIdValueObject(self::USER_ID),
            $plainToken,
        );
    }

    private function makeController(RefreshTokenRepositoryInterface $refreshTokenRepository): ApiIdentityAuthController
    {
        $controller = new ApiIdentityAuthController(
            new TotpService(),
            $this->createMock(UserMfaConfigRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            new RevokeRefreshTokenHandler($refreshTokenRepository),
        );

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(false);
        $controller->setContainer($container);

        return $controller;
    }
}
