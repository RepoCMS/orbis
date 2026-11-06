<?php

declare(strict_types=1);

namespace App\Shared\Presentation\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MeResponse',
    type: 'object',
    required: ['data'],
    properties: [
        new OA\Property(
            property: 'data',
            type: 'object',
            required: ['id', 'username', 'role', 'permissions'],
            properties: [
                new OA\Property(property: 'id', type: 'string', example: '01J...'),
                new OA\Property(property: 'username', type: 'string'),
                new OA\Property(
                    property: 'role',
                    type: 'object',
                    required: ['id', 'slug', 'name'],
                    properties: [
                        new OA\Property(property: 'id', type: 'string'),
                        new OA\Property(property: 'slug', type: 'string', example: 'tecnico'),
                        new OA\Property(property: 'name', type: 'string', example: 'Técnico'),
                    ],
                ),
                new OA\Property(
                    property: 'permissions',
                    type: 'array',
                    items: new OA\Items(type: 'string', example: 'ticket.view'),
                ),
            ],
        ),
    ],
)]
final class MeResponseSchema
{
}
