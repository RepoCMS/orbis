<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Spec 023 — Infrastructure for Organization special periods.
 *
 * Creates the vacation_periods, standby_periods and special_permit_requests
 * tables and backfills vacation/standby rows from the legacy
 * employee_special_periods table. The legacy table is intentionally kept;
 * its retirement is handled by a later migration.
 */
final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create vacation_periods, standby_periods, special_permit_requests and backfill from employee_special_periods';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('vacation_periods')) {
            $this->connection->executeStatement(<<<'SQL'
                CREATE TABLE vacation_periods (
                    id VARCHAR(26) NOT NULL,
                    employee_id VARCHAR(26) NOT NULL,
                    start_date DATE NOT NULL,
                    end_date DATE NOT NULL,
                    status VARCHAR(20) NOT NULL,
                    INDEX idx_vacation_periods_employee_id (employee_id),
                    INDEX idx_vacation_periods_status (status),
                    INDEX idx_vacation_periods_range (employee_id, start_date, end_date),
                    PRIMARY KEY(id)
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
                SQL);
        }

        if (!$schema->hasTable('standby_periods')) {
            $this->connection->executeStatement(<<<'SQL'
                CREATE TABLE standby_periods (
                    id VARCHAR(26) NOT NULL,
                    employee_id VARCHAR(26) NOT NULL,
                    start_date DATE NOT NULL,
                    end_date DATE NOT NULL,
                    status VARCHAR(20) NOT NULL,
                    notes VARCHAR(500) DEFAULT NULL,
                    INDEX idx_standby_periods_employee_id (employee_id),
                    INDEX idx_standby_periods_status (status),
                    INDEX idx_standby_periods_range (employee_id, start_date, end_date),
                    PRIMARY KEY(id)
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
                SQL);
        }

        if (!$schema->hasTable('special_permit_requests')) {
            $this->connection->executeStatement(<<<'SQL'
                CREATE TABLE special_permit_requests (
                    id VARCHAR(26) NOT NULL,
                    employee_id VARCHAR(26) NOT NULL,
                    type VARCHAR(10) NOT NULL,
                    start_date DATE NOT NULL,
                    end_date DATE NOT NULL,
                    reason VARCHAR(500) NOT NULL,
                    status VARCHAR(10) NOT NULL,
                    requested_by VARCHAR(26) DEFAULT NULL,
                    reviewed_by VARCHAR(26) DEFAULT NULL,
                    rejection_reason VARCHAR(500) DEFAULT NULL,
                    reviewed_at DATETIME DEFAULT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME DEFAULT NULL,
                    INDEX idx_special_permit_requests_employee_id (employee_id),
                    INDEX idx_special_permit_requests_status (status),
                    INDEX idx_special_permit_requests_range (employee_id, start_date, end_date),
                    PRIMARY KEY(id)
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
                SQL);
        }

        if (!$schema->hasTable('employee_special_periods')) {
            return;
        }

        $this->connection->executeStatement(<<<'SQL'
            INSERT IGNORE INTO vacation_periods (id, employee_id, start_date, end_date, status)
            SELECT id, employee_id, DATE(started_at), DATE(ended_at), status
            FROM employee_special_periods
            WHERE type = 'vacation'
            SQL);

        $this->connection->executeStatement(<<<'SQL'
            INSERT IGNORE INTO standby_periods (id, employee_id, start_date, end_date, status, notes)
            SELECT id, employee_id, DATE(started_at), DATE(ended_at), status, notes
            FROM employee_special_periods
            WHERE type = 'standby'
            SQL);
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('special_permit_requests')) {
            $this->connection->executeStatement('DROP TABLE special_permit_requests');
        }

        if ($schema->hasTable('standby_periods')) {
            $this->connection->executeStatement('DROP TABLE standby_periods');
        }

        if ($schema->hasTable('vacation_periods')) {
            $this->connection->executeStatement('DROP TABLE vacation_periods');
        }
    }
}
