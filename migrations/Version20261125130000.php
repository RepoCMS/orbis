<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extend purchase orders with supplier, currency and delivery metadata';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE purchase_orders ADD supplier_id VARCHAR(26) DEFAULT NULL, ADD external_reference VARCHAR(100) DEFAULT NULL, ADD currency VARCHAR(3) NOT NULL DEFAULT 'USD', ADD exchange_rate NUMERIC(18, 6) DEFAULT NULL, ADD incoterm VARCHAR(20) DEFAULT NULL, ADD ordered_at DATETIME DEFAULT NULL, ADD expected_at DATETIME DEFAULT NULL, ADD sent_at DATETIME DEFAULT NULL, ADD closed_at DATETIME DEFAULT NULL");
        $this->addSql('UPDATE purchase_orders SET ordered_at = created_at WHERE ordered_at IS NULL');
        $this->addSql('CREATE INDEX idx_purchase_orders_supplier ON purchase_orders (supplier_id)');
        $this->addSql('CREATE INDEX idx_purchase_orders_expected_at ON purchase_orders (expected_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_purchase_orders_expected_at ON purchase_orders');
        $this->addSql('DROP INDEX idx_purchase_orders_supplier ON purchase_orders');
        $this->addSql('ALTER TABLE purchase_orders DROP supplier_id, DROP external_reference, DROP currency, DROP exchange_rate, DROP incoterm, DROP ordered_at, DROP expected_at, DROP sent_at, DROP closed_at');
    }
}
