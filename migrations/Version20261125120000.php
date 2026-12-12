<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add supplier catalog for procurement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_suppliers (code VARCHAR(50) NOT NULL, name VARCHAR(150) NOT NULL, country VARCHAR(80) DEFAULT NULL, currency VARCHAR(3) NOT NULL, payment_terms VARCHAR(100) DEFAULT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_inventory_suppliers_active (active), UNIQUE INDEX uq_inventory_suppliers_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_suppliers');
    }
}
