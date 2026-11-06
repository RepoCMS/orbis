<?php

declare(strict_types=1);

namespace App\Shared\Presentation\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Orbis API',
    description: 'Contrato API-first de Orbis. Alcance inicial: autenticación y tickets.',
)]
#[OA\Server(url: '/', description: 'Servidor actual')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'JWT emitido por /api/v1/auth/jwt/login.',
)]
#[OA\Tag(name: 'Auth', description: 'Autenticación y capacidades del usuario actual')]
#[OA\Tag(name: 'Tickets', description: 'Gestión de tickets de soporte')]
final class OpenApiDocument
{
}
