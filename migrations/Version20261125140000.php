<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create processed_commands table for command idempotency';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE processed_commands (id VARCHAR(26) NOT NULL, command_type VARCHAR(255) NOT NULL, idempotency_key VARCHAR(64) NOT NULL, processed_by VARCHAR(26) NOT NULL, processed_at DATETIME NOT NULL, UNIQUE INDEX uq_processed_commands_type_key (command_type, idempotency_key), INDEX idx_processed_commands_processed_by (processed_by), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE processed_commands');
    }
}
