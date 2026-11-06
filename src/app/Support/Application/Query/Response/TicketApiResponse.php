<?php

declare(strict_types=1);

namespace App\Support\Application\Query\Response;

use App\Support\Domain\Entities\Ticket;

final readonly class TicketApiResponse
{
    private const STATUS_LABELS = [
        'created'         => 'Creado',
        'assigned'        => 'Asignado',
        'in_transit_out'  => 'En tránsito (ida)',
        'waiting'         => 'En espera',
        'in_assistance'   => 'En asistencia',
        'paused'          => 'Pausado',
        'in_transit_back' => 'En tránsito (vuelta)',
        'pending_closure' => 'Pendiente de cierre',
        'closed'          => 'Cerrado',
        'cancelled'       => 'Cancelado',
        'reopened'        => 'Reabierto',
    ];

    private const SERVICE_TYPE_LABELS = [
        'preaslistamiento' => 'Pre-alistamiento',
        'instalacion'      => 'Instalación',
        'desinstalacion'   => 'Desinstalación',
        'visita'           => 'Visita',
        'activacion'       => 'Activación',
        'desactivacion'    => 'Desactivación',
        'correctivo'       => 'Correctivo',
        'mantenimiento'    => 'Mantenimiento',
    ];

    public function __construct(
        public string $id,
        public string $ticketNumber,
        public string $clientId,
        public string $terminalAssignmentId,
        public string $serviceType,
        public string $serviceTypeLabel,
        public string $status,
        public string $statusLabel,
        public string $description,
        public string $createdBy,
        public string $createdAt,
        public ?string $scheduledAt,
        public ?string $slaDeadlineAt,
        public ?string $closedAt,
        public ?string $cancelledAt,
        public ?string $cancellationReason,
    ) {
    }

    public static function fromEntity(Ticket $ticket, bool $redactInternal = false): self
    {
        $serviceType = $ticket->serviceType()->value;
        $status = $ticket->status()->value;

        return new self(
            id: (string) $ticket->id(),
            ticketNumber: $ticket->ticketNumber(),
            clientId: $ticket->clientId(),
            terminalAssignmentId: $ticket->terminalAssignmentId(),
            serviceType: $serviceType,
            serviceTypeLabel: self::SERVICE_TYPE_LABELS[$serviceType],
            status: $status,
            statusLabel: self::STATUS_LABELS[$status],
            description: $ticket->description(),
            createdBy: $ticket->createdBy(),
            createdAt: $ticket->createdAt()->format(\DateTimeInterface::ATOM),
            scheduledAt: $ticket->scheduledAt()?->format(\DateTimeInterface::ATOM),
            slaDeadlineAt: $ticket->slaDeadlineAt()?->format(\DateTimeInterface::ATOM),
            closedAt: $ticket->closedAt()?->format(\DateTimeInterface::ATOM),
            cancelledAt: $ticket->cancelledAt()?->format(\DateTimeInterface::ATOM),
            cancellationReason: $redactInternal ? null : $ticket->cancellationReason(),
        );
    }
}
