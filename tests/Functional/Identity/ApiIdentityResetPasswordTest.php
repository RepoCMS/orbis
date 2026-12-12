<?php

declare(strict_types=1);

namespace App\Tests\Functional\Identity;

use App\Tests\Functional\FunctionalTestCase;

final class ApiIdentityResetPasswordTest extends FunctionalTestCase
{
    public function testAcceptsLegacyPasswordField(): void
    {
        $client = static::createClient();

        $response = $this->jsonRequest($client, 'POST', '/api/v1/auth/reset-password', [
            'token' => str_repeat('a', 64),
            'password' => 'Orbis2026!',
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertArrayHasKey('error', $this->decodeJsonResponse($response));
    }

    public function testRejectsMissingTokenAndPassword(): void
    {
        $client = static::createClient();

        $response = $this->jsonRequest($client, 'POST', '/api/v1/auth/reset-password', []);

        self::assertSame(400, $response->getStatusCode());
        self::assertArrayHasKey('error', $this->decodeJsonResponse($response));
    }
}
