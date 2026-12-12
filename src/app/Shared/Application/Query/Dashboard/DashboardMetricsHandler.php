<?php

declare(strict_types=1);

namespace App\Shared\Application\Query\Dashboard;

use Doctrine\DBAL\Connection;

/**
 * Recopila métricas operacionales para el dashboard principal.
 * Usa DBAL nativo para evitar cargar entidades completas solo para conteos.
 */
final readonly class DashboardMetricsHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function __invoke(string $range = 'today', ?string $dateFrom = null, ?string $dateTo = null): DashboardMetrics
    {
        $today      = (new \DateTimeImmutable())->format('Y-m-d');
        $yesterday  = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
        $monthStart = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');

        if ($range === 'today') {
            return new DashboardMetrics(
                ticketsOpenTotal:            $this->countTicketsOpen(),
                ticketsCreatedToday:         $this->countTicketsCreatedToday($today),
                ticketsCreatedYesterday:     $this->countTicketsCreatedToday($yesterday),
                ticketsByServiceType:        $this->ticketsByServiceType(),
                ticketsClosedThisMonth:      $this->countTicketsClosedThisMonth($monthStart),
                repairsInProgress:           $this->countRepairsInProgress(),
                repairsCompletedToday:       $this->countRepairsCompletedOn($today),
                repairsCompletedYesterday:   $this->countRepairsCompletedOn($yesterday),
                stockMovementsToday:         $this->countStockMovementsToday($today),
                stockMovementsYesterday:     $this->countStockMovementsToday($yesterday),
                stockAlerts:                 $this->getStockAlerts(),
                recentTickets:               $this->getRecentTickets(),
            );
        }

        $period = $this->resolvePeriod($range, $dateFrom, $dateTo);

        return new DashboardMetrics(
            ticketsOpenTotal:            $this->countTicketsOpen(),
            ticketsCreatedToday:         $this->countTicketsScheduledBetween($period['from'], $period['to']),
            ticketsCreatedYesterday:     $this->countTicketsScheduledBetween($period['previousFrom'], $period['previousTo']),
            ticketsByServiceType:        $this->ticketsByServiceType(),
            ticketsClosedThisMonth:      $this->countTicketsClosedThisMonth($monthStart),
            repairsInProgress:           $this->countRepairsInProgress(),
            repairsCompletedToday:       $this->countRepairsCompletedBetween($period['from'], $period['to']),
            repairsCompletedYesterday:   $this->countRepairsCompletedBetween($period['previousFrom'], $period['previousTo']),
            stockMovementsToday:         $this->countStockMovementsBetween($period['from'], $period['to']),
            stockMovementsYesterday:     $this->countStockMovementsBetween($period['previousFrom'], $period['previousTo']),
            stockAlerts:                 $this->getStockAlerts(),
            recentTickets:               $this->getRecentTickets(),
            rangeLabel:                  $period['label'],
            comparisonLabel:             $period['comparisonLabel'],
        );
    }

    /**
     * @return array{from: string, to: string, previousFrom: string, previousTo: string, label: string, comparisonLabel: string}
     */
    private function resolvePeriod(string $range, ?string $dateFrom, ?string $dateTo): array
    {
        $today = new \DateTimeImmutable('today');

        $from = match ($range) {
            'yesterday'   => $today->modify('-1 day'),
            'this_week'   => $today->modify('monday this week'),
            'last_week'   => $today->modify('monday last week'),
            'this_month'  => $today->modify('first day of this month'),
            'last_month'  => $today->modify('first day of last month'),
            default       => null,
        };

        $label = match ($range) {
            'yesterday'   => 'ayer',
            'this_week'   => 'esta semana',
            'last_week'   => 'semana pasada',
            'this_month'  => 'este mes',
            'last_month'  => 'mes pasado',
            'custom'      => 'rango seleccionado',
            default       => 'hoy',
        };

        $comparisonLabel = match ($range) {
            'yesterday'   => 'anteayer',
            'this_week'   => 'semana pasada',
            'last_week'   => 'semana anterior',
            'this_month'  => 'mes pasado',
            'last_month'  => 'mes anterior',
            'custom'      => 'período anterior',
            default       => 'ayer',
        };

        if ($range === 'last_week') {
            $from = $today->modify('monday last week');
            $to   = $today->modify('sunday last week');
        } elseif ($range === 'last_month') {
            $from = $today->modify('first day of last month');
            $to   = $today->modify('last day of last month');
        } elseif ($range === 'custom') {
            $from = $this->parseDate($dateFrom);
            $to   = $this->parseDate($dateTo);

            if ($from === null || $to === null) {
                $from = $today;
                $to   = $today;
                $label = 'hoy';
                $comparisonLabel = 'ayer';
            }
        } else {
            $to = $range === 'yesterday' ? $from : $today;
        }

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        $days       = (int) $from->diff($to)->days + 1;
        $previousTo = $from->modify('-1 day');
        $previousFrom = $previousTo->modify(sprintf('-%d days', $days - 1));

        return [
            'from'            => $from->format('Y-m-d'),
            'to'              => $to->format('Y-m-d'),
            'previousFrom'    => $previousFrom->format('Y-m-d'),
            'previousTo'      => $previousTo->format('Y-m-d'),
            'label'           => $label,
            'comparisonLabel' => $comparisonLabel,
        ];
    }

    private function parseDate(?string $date): ?\DateTimeImmutable
    {
        if ($date === null || $date === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $date);

        return $parsed === false ? null : $parsed;
    }

    private function countTicketsOpen(): int
    {
        $sql = "SELECT COUNT(*) FROM tickets WHERE status NOT IN ('closed','cancelled') AND deleted_at IS NULL";

        return (int) $this->connection->fetchOne($sql);
    }

    private function countTicketsCreatedToday(string $date): int
    {
        // Tickets are identified by ULIDs (no explicit created_at); use scheduled_at as proxy
        $sql = 'SELECT COUNT(*) FROM tickets WHERE DATE(scheduled_at) = :d AND deleted_at IS NULL';
        $result = $this->connection->fetchOne($sql, ['d' => $date]);

        return (int) ($result ?? 0);
    }

    private function countTicketsScheduledBetween(string $from, string $to): int
    {
        $sql = 'SELECT COUNT(*) FROM tickets WHERE DATE(scheduled_at) BETWEEN :from AND :to AND deleted_at IS NULL';
        $result = $this->connection->fetchOne($sql, ['from' => $from, 'to' => $to]);

        return (int) ($result ?? 0);
    }

    private function ticketsByServiceType(): array
    {
        $sql = "
            SELECT service_type, COUNT(*) as total
            FROM tickets
            WHERE status NOT IN ('closed','cancelled') AND deleted_at IS NULL
            GROUP BY service_type
            ORDER BY total DESC
        ";

        return $this->connection->fetchAllAssociative($sql);
    }

    private function countTicketsClosedThisMonth(string $monthStart): int
    {
        $sql = "SELECT COUNT(*) FROM tickets WHERE status = 'closed' AND DATE(closed_at) >= :d AND deleted_at IS NULL";
        $result = $this->connection->fetchOne($sql, ['d' => $monthStart]);

        return (int) ($result ?? 0);
    }

    private function countRepairsInProgress(): int
    {
        $sql = "SELECT COUNT(*) FROM repairs WHERE status IN ('pending', 'in_progress')";
        $result = $this->connection->fetchOne($sql);

        return (int) ($result ?? 0);
    }

    private function countRepairsCompletedOn(string $date): int
    {
        $sql = "SELECT COUNT(*) FROM repairs WHERE status = 'completed' AND DATE(completed_at) = :d";
        $result = $this->connection->fetchOne($sql, ['d' => $date]);

        return (int) ($result ?? 0);
    }

    private function countStockMovementsToday(string $date): int
    {
        $sql = 'SELECT COUNT(*) FROM stock_movements WHERE DATE(created_at) = :d';
        $result = $this->connection->fetchOne($sql, ['d' => $date]);

        return (int) ($result ?? 0);
    }

    private function countRepairsCompletedBetween(string $from, string $to): int
    {
        $sql = "SELECT COUNT(*) FROM repairs WHERE status = 'completed' AND DATE(completed_at) BETWEEN :from AND :to";
        $result = $this->connection->fetchOne($sql, ['from' => $from, 'to' => $to]);

        return (int) ($result ?? 0);
    }

    private function countStockMovementsBetween(string $from, string $to): int
    {
        $sql = 'SELECT COUNT(*) FROM stock_movements WHERE DATE(created_at) BETWEEN :from AND :to';
        $result = $this->connection->fetchOne($sql, ['from' => $from, 'to' => $to]);

        return (int) ($result ?? 0);
    }

    /** @return array<array{productName: string, code: string, locationName: string, current: int, alert_threshold: int}> */
    private function getStockAlerts(): array
    {
        // Stock items below minimum threshold
        $sql = "
            SELECT
                p.name       AS productName,
                p.code,
                l.name       AS locationName,
                sm.alert_threshold,
                COALESCE(ns.quantity, 0) AS current
            FROM stock_minimums sm
            INNER JOIN products p ON p.id = sm.product_id AND p.deleted_at IS NULL
            INNER JOIN stock_locations l ON l.id = sm.location_id AND l.deleted_at IS NULL
            LEFT JOIN nonserialized_stock ns ON ns.product_id = sm.product_id
                AND ns.location_id = sm.location_id
                AND ns.status = 'disponible'
                AND ns.deleted_at IS NULL
            WHERE COALESCE(ns.quantity, 0) < sm.alert_threshold
            ORDER BY (sm.alert_threshold - COALESCE(ns.quantity, 0)) DESC
            LIMIT 5
        ";

        return $this->connection->fetchAllAssociative($sql);
    }

    /** @return array<array{id: string, ticketNumber: string, status: string, serviceType: string, scheduledAt: string|null}> */
    private function getRecentTickets(): array
    {
        $sql = '
            SELECT
                t.id,
                t.ticket_number AS ticketNumber,
                t.status,
                t.service_type  AS serviceType,
                t.scheduled_at  AS scheduledAt
            FROM tickets t
            WHERE t.deleted_at IS NULL
            ORDER BY t.id DESC
            LIMIT 10
        ';

        return $this->connection->fetchAllAssociative($sql);
    }
}
