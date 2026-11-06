<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261027120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create missing Inventory tables: consumables, physical counts, repair evidences, sub-locations and technician loans';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_repair_consumables (repair_id VARCHAR(26) NOT NULL, product_id VARCHAR(26) NOT NULL, product_code VARCHAR(50) NOT NULL, product_name VARCHAR(150) NOT NULL, quantity INT NOT NULL, unit_cost DOUBLE PRECISION DEFAULT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_inventory_repair_consumables_repair_id (repair_id), INDEX idx_inventory_repair_consumables_product_id (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_physical_counts (location_id VARCHAR(26) NOT NULL, counted_by VARCHAR(26) NOT NULL, notes LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, approved_at DATETIME DEFAULT NULL, rejected_at DATETIME DEFAULT NULL, rejection_reason LONGTEXT DEFAULT NULL, approved_by VARCHAR(26) DEFAULT NULL, id VARCHAR(26) NOT NULL, INDEX idx_inventory_physical_counts_location_id (location_id), INDEX idx_inventory_physical_counts_status (status), INDEX idx_inventory_physical_counts_deleted_at (deleted_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_physical_count_items (product_code VARCHAR(50) NOT NULL, expected_qty INT NOT NULL, counted_qty INT NOT NULL, difference INT NOT NULL, notes LONGTEXT DEFAULT NULL, id VARCHAR(26) NOT NULL, physical_count_id VARCHAR(26) NOT NULL, INDEX idx_inventory_physical_count_items_count_id (physical_count_id), INDEX idx_inventory_physical_count_items_product_code (product_code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_repair_evidences (repair_id VARCHAR(26) NOT NULL, file_path VARCHAR(500) NOT NULL, type VARCHAR(20) NOT NULL, uploaded_by VARCHAR(26) NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_inventory_repair_evidences_repair_id (repair_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_sub_locations (location_id VARCHAR(26) NOT NULL, type VARCHAR(20) NOT NULL, name VARCHAR(150) NOT NULL, code VARCHAR(50) NOT NULL, depth INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, id VARCHAR(26) NOT NULL, parent_id VARCHAR(26) DEFAULT NULL, INDEX idx_inventory_sub_locations_location_id (location_id), INDEX idx_inventory_sub_locations_parent_id (parent_id), INDEX idx_inventory_sub_locations_code (code), INDEX idx_inventory_sub_locations_deleted_at (deleted_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inventory_technician_loans (serialized_stock_id VARCHAR(26) NOT NULL, from_technician_id VARCHAR(26) NOT NULL, to_technician_id VARCHAR(26) NOT NULL, ticket_id VARCHAR(26) DEFAULT NULL, status VARCHAR(20) NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, approved_by VARCHAR(26) DEFAULT NULL, approved_at DATETIME DEFAULT NULL, rejected_by VARCHAR(26) DEFAULT NULL, rejected_at DATETIME DEFAULT NULL, rejection_reason LONGTEXT DEFAULT NULL, cancelled_by VARCHAR(26) DEFAULT NULL, id VARCHAR(26) NOT NULL, INDEX idx_inventory_technician_loans_stock_id (serialized_stock_id), INDEX idx_inventory_technician_loans_from (from_technician_id), INDEX idx_inventory_technician_loans_to (to_technician_id), INDEX idx_inventory_technician_loans_status (status), INDEX idx_inventory_technician_loans_deleted (deleted_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE inventory_physical_count_items ADD CONSTRAINT FK_5A701F0B3C3DE57 FOREIGN KEY (physical_count_id) REFERENCES inventory_physical_counts (id)');
        $this->addSql('ALTER TABLE inventory_sub_locations ADD CONSTRAINT FK_66E6CFF0727ACA70 FOREIGN KEY (parent_id) REFERENCES inventory_sub_locations (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_physical_count_items DROP FOREIGN KEY FK_5A701F0B3C3DE57');
        $this->addSql('ALTER TABLE inventory_sub_locations DROP FOREIGN KEY FK_66E6CFF0727ACA70');
        $this->addSql('DROP TABLE inventory_repair_consumables');
        $this->addSql('DROP TABLE inventory_physical_count_items');
        $this->addSql('DROP TABLE inventory_physical_counts');
        $this->addSql('DROP TABLE inventory_repair_evidences');
        $this->addSql('DROP TABLE inventory_sub_locations');
        $this->addSql('DROP TABLE inventory_technician_loans');
    }
}
