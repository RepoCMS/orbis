<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extend purchase order items with pricing, status and backorder metadata';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE purchase_order_items ADD part_number_revision_id VARCHAR(26) DEFAULT NULL, ADD description VARCHAR(255) DEFAULT NULL, ADD unit_price NUMERIC(12, 2) DEFAULT NULL, ADD discount NUMERIC(12, 2) DEFAULT NULL, ADD tax_rate NUMERIC(5, 2) DEFAULT NULL, ADD expected_at DATETIME DEFAULT NULL, ADD status VARCHAR(20) NOT NULL DEFAULT 'pending', ADD notes VARCHAR(500) DEFAULT NULL, ADD backorder_expected_at DATETIME DEFAULT NULL, ADD backorder_closed_at DATETIME DEFAULT NULL, ADD backorder_close_reason VARCHAR(255) DEFAULT NULL");
        $this->addSql("UPDATE purchase_order_items SET status = CASE WHEN quantity_received >= quantity_ordered THEN 'received' WHEN quantity_received > 0 THEN 'partial' ELSE 'pending' END");
        $this->addSql('CREATE INDEX idx_purchase_order_items_status ON purchase_order_items (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_purchase_order_items_status ON purchase_order_items');
        $this->addSql('ALTER TABLE purchase_order_items DROP part_number_revision_id, DROP description, DROP unit_price, DROP discount, DROP tax_rate, DROP expected_at, DROP status, DROP notes, DROP backorder_expected_at, DROP backorder_closed_at, DROP backorder_close_reason');
    }
}
