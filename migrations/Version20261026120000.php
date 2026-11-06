<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261026120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ticket created_at and assignment released_at with backfill';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tickets ADD created_at DATETIME DEFAULT NULL');
        $this->addSql("SET time_zone = '+00:00'");
        $this->addSql('UPDATE tickets SET created_at = FROM_UNIXTIME(CONV(SUBSTR(id, 1, 10), 16, 10) / 1000) WHERE created_at IS NULL');
        $this->addSql('ALTER TABLE tickets MODIFY created_at DATETIME NOT NULL');
        $this->addSql('CREATE INDEX idx_tickets_created_at ON tickets (created_at)');

        $this->addSql('ALTER TABLE ticket_assignments ADD released_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_ticket_assignments_ticket_released ON ticket_assignments (ticket_id, released_at)');
        $this->addSql(<<<'SQL'
            UPDATE ticket_assignments prev
            JOIN ticket_assignments next
              ON next.ticket_id = prev.ticket_id
             AND next.reassigned_from = prev.employee_id
             AND next.is_in_charge = 1
             AND (next.assigned_at > prev.assigned_at
                  OR (next.assigned_at = prev.assigned_at AND next.id > prev.id))
            SET prev.released_at = next.assigned_at
            WHERE prev.is_in_charge = 1
              AND prev.released_at IS NULL
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_ticket_assignments_ticket_released ON ticket_assignments');
        $this->addSql('ALTER TABLE ticket_assignments DROP released_at');
        $this->addSql('DROP INDEX idx_tickets_created_at ON tickets');
        $this->addSql('ALTER TABLE tickets DROP created_at');
    }
}
