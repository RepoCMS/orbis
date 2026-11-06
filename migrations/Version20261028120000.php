<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261028120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add entry source, purchase order, costs and movement traceability; make serial numbers globally unique';
    }

    public function up(Schema $schema): void
    {
        $duplicateSerials = $this->connection->fetchAllAssociative(
            'SELECT serial_number, COUNT(*) AS total FROM serialized_stock GROUP BY serial_number HAVING COUNT(*) > 1'
        );

        $this->abortIf(
            $duplicateSerials !== [],
            'No se puede aplicar la unicidad global de seriales. Duplicados: '
            . implode(', ', array_column($duplicateSerials, 'serial_number'))
        );

        $duplicateEntrySerials = $this->connection->fetchAllAssociative(
            'SELECT entry_id, serial_number, COUNT(*) AS total FROM inventory_entry_items WHERE serial_number IS NOT NULL GROUP BY entry_id, serial_number HAVING COUNT(*) > 1'
        );

        $this->abortIf(
            $duplicateEntrySerials !== [],
            'No se puede aplicar la unicidad de seriales por entrada. Duplicados: '
            . implode(', ', array_column($duplicateEntrySerials, 'serial_number'))
        );

        $this->addSql('ALTER TABLE inventory_entries ADD source_type VARCHAR(20) DEFAULT NULL');
        $this->addSql("UPDATE inventory_entries SET source_type = 'unknown' WHERE source_type IS NULL");
        $this->addSql('ALTER TABLE inventory_entries MODIFY source_type VARCHAR(20) NOT NULL');
        $this->addSql('ALTER TABLE inventory_entries ADD origin_reference VARCHAR(255) DEFAULT NULL');
        $this->addSql("UPDATE inventory_entries SET origin_reference = 'Migración legacy' WHERE origin_reference IS NULL");
        $this->addSql('ALTER TABLE inventory_entries ADD total_cost DECIMAL(12, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE inventory_entries ADD purchase_order_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_inventory_entries_source_type ON inventory_entries (source_type)');

        $this->addSql('ALTER TABLE inventory_entry_items ADD unit_cost DECIMAL(12, 2) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uq_inventory_entry_items_entry_serial ON inventory_entry_items (entry_id, serial_number)');

        $this->addSql('ALTER TABLE stock_movements ADD source_entry_item_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('ALTER TABLE stock_movements ADD created_by_user_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_stock_movements_source_entry_item_id ON stock_movements (source_entry_item_id)');

        $this->addSql('ALTER TABLE serialized_stock DROP INDEX uq_serialized_stock_product_serial');
        $this->addSql('CREATE UNIQUE INDEX uq_serialized_stock_serial ON serialized_stock (serial_number)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uq_serialized_stock_serial ON serialized_stock');
        $this->addSql('CREATE UNIQUE INDEX uq_serialized_stock_product_serial ON serialized_stock (product_id, serial_number)');
        $this->addSql('DROP INDEX idx_stock_movements_source_entry_item_id ON stock_movements');
        $this->addSql('ALTER TABLE stock_movements DROP created_by_user_id');
        $this->addSql('ALTER TABLE stock_movements DROP source_entry_item_id');
        $this->addSql('DROP INDEX uq_inventory_entry_items_entry_serial ON inventory_entry_items');
        $this->addSql('ALTER TABLE inventory_entry_items DROP unit_cost');
        $this->addSql('DROP INDEX idx_inventory_entries_source_type ON inventory_entries');
        $this->addSql('ALTER TABLE inventory_entries DROP purchase_order_id');
        $this->addSql('ALTER TABLE inventory_entries DROP total_cost');
        $this->addSql('ALTER TABLE inventory_entries DROP origin_reference');
        $this->addSql('ALTER TABLE inventory_entries DROP source_type');
    }
}
