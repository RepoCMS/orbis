<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Spec 022 — Fase 1: timestamps de auditoría en User/Contact y teléfono compartido.
 * Adelanta la parte de timestamps de la migración M3 del spec.
 */
final class Version20261212120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add created_at/updated_at to identity_users and client_contacts; normalize employees.phone_number to 10 chars';
    }

    public function up(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if ($schemaManager->tablesExist(['identity_users'])) {
            $columns = $schemaManager->listTableColumns('identity_users');

            if (!isset($columns['created_at'])) {
                $this->addSql('ALTER TABLE identity_users ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT \'(DC2Type:datetime_immutable)\'');
                $this->addSql('ALTER TABLE identity_users ALTER COLUMN created_at DROP DEFAULT');
            }

            if (!isset($columns['updated_at'])) {
                $this->addSql('ALTER TABLE identity_users ADD updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
            }
        }

        if ($schemaManager->tablesExist(['client_contacts'])) {
            $columns = $schemaManager->listTableColumns('client_contacts');

            if (!isset($columns['created_at'])) {
                $this->addSql('ALTER TABLE client_contacts ADD created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT \'(DC2Type:datetime_immutable)\'');
                $this->addSql('ALTER TABLE client_contacts ALTER COLUMN created_at DROP DEFAULT');
            }

            if (!isset($columns['updated_at'])) {
                $this->addSql('ALTER TABLE client_contacts ADD updated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
            }
        }

        if ($schemaManager->tablesExist(['employees'])) {
            $this->addSql(<<<'SQL'
                UPDATE employees
                SET phone_number = REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '(', ''), ')', '')
                SQL);
            $this->addSql('ALTER TABLE employees MODIFY phone_number VARCHAR(10) NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if ($schemaManager->tablesExist(['identity_users'])) {
            $columns = $schemaManager->listTableColumns('identity_users');

            if (isset($columns['updated_at'])) {
                $this->addSql('ALTER TABLE identity_users DROP updated_at');
            }

            if (isset($columns['created_at'])) {
                $this->addSql('ALTER TABLE identity_users DROP created_at');
            }
        }

        if ($schemaManager->tablesExist(['client_contacts'])) {
            $columns = $schemaManager->listTableColumns('client_contacts');

            if (isset($columns['updated_at'])) {
                $this->addSql('ALTER TABLE client_contacts DROP updated_at');
            }

            if (isset($columns['created_at'])) {
                $this->addSql('ALTER TABLE client_contacts DROP created_at');
            }
        }
    }
}
