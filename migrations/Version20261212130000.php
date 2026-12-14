<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Spec 022 — Fase 2: la relación Persona↔User es 1:1 y vive en el lado Persona
 * (employees.user_id / client_contacts.user_id). Se elimina el vínculo inverso
 * legado identity_users.linked_employee_id.
 */
final class Version20261212130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop legacy identity_users.linked_employee_id column (Persona→User relation now lives on Persona)';
    }

    public function up(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['identity_users'])) {
            return;
        }

        $columns = $schemaManager->listTableColumns('identity_users');

        if (isset($columns['linked_employee_id'])) {
            $this->addSql('ALTER TABLE identity_users DROP linked_employee_id');
        }
    }

    public function down(Schema $schema): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['identity_users'])) {
            return;
        }

        $columns = $schemaManager->listTableColumns('identity_users');

        if (!isset($columns['linked_employee_id'])) {
            $this->addSql('ALTER TABLE identity_users ADD linked_employee_id VARCHAR(26) DEFAULT NULL');
        }
    }
}
