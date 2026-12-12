<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create inventory entry procurement extension for purchase receipts';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_entry_procurement (entry_id VARCHAR(26) NOT NULL, supplier_invoice VARCHAR(255) DEFAULT NULL, packing_list VARCHAR(255) DEFAULT NULL, currency VARCHAR(3) NOT NULL, exchange_rate NUMERIC(18, 6) NOT NULL, received_at DATE NOT NULL, received_by VARCHAR(26) NOT NULL, evidence_ids JSON NOT NULL, notes VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_inventory_entry_procurement_received_by (received_by), PRIMARY KEY(entry_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_entry_procurement');
    }
}
