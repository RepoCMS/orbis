<?php

declare(strict_types=1);

namespace App\Shared\Presentation\OpenApi\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'Ticket',
    type: 'object',
    required: [
        'id',
        'ticketNumber',
        'clientId',
        'terminalAssignmentId',
        'serviceType',
        'status',
        'description',
        'createdBy',
    ],
    properties: [
        new OA\Property(property: 'id', type: 'string'),
        new OA\Property(property: 'ticketNumber', type: 'string'),
        new OA\Property(property: 'clientId', type: 'string'),
        new OA\Property(property: 'terminalAssignmentId', type: 'string'),
        new OA\Property(property: 'serviceType', type: 'string'),
        new OA\Property(property: 'serviceTypeLabel', type: 'string'),
        new OA\Property(property: 'status', type: 'string'),
        new OA\Property(property: 'statusLabel', type: 'string'),
        new OA\Property(property: 'description', type: 'string'),
        new OA\Property(property: 'createdBy', type: 'string'),
        new OA\Property(property: 'scheduledAt', type: 'string', format: 'date-time'),
        new OA\Property(property: 'slaDeadlineAt', type: 'string', format: 'date-time'),
        new OA\Property(property: 'closedAt', type: 'string', format: 'date-time'),
        new OA\Property(property: 'cancelledAt', type: 'string', format: 'date-time'),
        new OA\Property(property: 'cancellationReason', type: 'string'),
    ],
)]
final class TicketSchema
{
}
