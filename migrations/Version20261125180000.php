<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add cost layers, landed costs and cost layer adjustments';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_cost_layers (
                id VARCHAR(26) NOT NULL,
                entry_id VARCHAR(26) DEFAULT NULL,
                entry_item_id VARCHAR(26) DEFAULT NULL,
                product_id VARCHAR(26) NOT NULL,
                part_instance_id VARCHAR(26) DEFAULT NULL,
                received_quantity INT NOT NULL,
                remaining_quantity INT NOT NULL,
                unit_cost NUMERIC(12, 2) NOT NULL,
                allocated_landed_cost NUMERIC(12, 2) NOT NULL,
                landed_unit_cost NUMERIC(12, 2) NOT NULL,
                currency VARCHAR(3) NOT NULL,
                exchange_rate NUMERIC(18, 6) NOT NULL,
                base_unit_cost NUMERIC(12, 2) NOT NULL,
                received_at DATE NOT NULL,
                status VARCHAR(20) NOT NULL,
                source VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE INDEX uq_inventory_cost_layers_entry_item (entry_item_id),
                INDEX idx_inventory_cost_layers_product_status (product_id, status),
                INDEX idx_inventory_cost_layers_entry (entry_id),
                INDEX idx_inventory_cost_layers_received_at (received_at),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_landed_costs (
                id VARCHAR(26) NOT NULL,
                entry_id VARCHAR(26) NOT NULL,
                type VARCHAR(20) NOT NULL,
                amount NUMERIC(12, 2) NOT NULL,
                base_amount NUMERIC(12, 2) NOT NULL,
                currency VARCHAR(3) NOT NULL,
                exchange_rate NUMERIC(18, 6) NOT NULL,
                allocation_method VARCHAR(20) NOT NULL,
                document_reference VARCHAR(100) DEFAULT NULL,
                recoverable_tax TINYINT(1) NOT NULL,
                status VARCHAR(20) NOT NULL,
                allocated_at DATETIME DEFAULT NULL,
                notes VARCHAR(500) DEFAULT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_inventory_landed_costs_entry (entry_id),
                INDEX idx_inventory_landed_costs_status (status),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE inventory_cost_layer_adjustments (
                id VARCHAR(26) NOT NULL,
                cost_layer_id VARCHAR(26) NOT NULL,
                landed_cost_id VARCHAR(26) NOT NULL,
                quantity INT NOT NULL,
                previous_landed_unit_cost NUMERIC(12, 2) NOT NULL,
                new_landed_unit_cost NUMERIC(12, 2) NOT NULL,
                amount NUMERIC(12, 2) NOT NULL,
                reason VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL,
                created_by VARCHAR(26) NOT NULL,
                INDEX idx_inventory_cost_layer_adjustments_layer (cost_layer_id),
                INDEX idx_inventory_cost_layer_adjustments_landed_cost (landed_cost_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_cost_layer_adjustments');
        $this->addSql('DROP TABLE inventory_landed_costs');
        $this->addSql('DROP TABLE inventory_cost_layers');
    }
}
