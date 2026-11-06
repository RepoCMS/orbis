<?php

declare(strict_types=1);

namespace App\Shared\Presentation\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ErrorResponse',
    type: 'object',
    required: ['error'],
    properties: [
        new OA\Property(property: 'error', type: 'string'),
    ],
)]
final class ErrorResponseSchema
{
}
