<?php

declare(strict_types=1);

namespace App\Support\Application\Query\GetActiveTerminalAssignments;

use Doctrine\DBAL\Connection;

final readonly class GetActiveTerminalAssignmentsHandler
{
    public function __construct(
        private Connection $dbal,
    ) {
    }

    /**
     * Returns active terminal assignments for a given client.
     *
     * @return array<int, array{id: string, assignment_name: string, id_assigned_by_client: ?string}>
     */
    public function __invoke(GetActiveTerminalAssignmentsQuery $query): array
    {
        return $this->dbal->fetchAllAssociative(
            "SELECT ta.id, ta.name AS assignment_name, ta.id_assigned_by_client
             FROM client_terminal_assignments ta
             INNER JOIN client_terminals t ON t.id = ta.terminal_id AND t.deleted_at IS NULL AND t.client_id = :clientId
             INNER JOIN client_sites s ON s.id = ta.site_id AND s.deleted_at IS NULL AND s.client_id = :clientId
             WHERE ta.status = 'operative' AND ta.deleted_at IS NULL
             ORDER BY s.name, ta.name",
            ['clientId' => $query->clientId],
        );
    }
}
