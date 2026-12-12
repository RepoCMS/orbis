<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261113152240 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add parts lifecycle, traceability, installations, returns and repair policies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_part_number_revisions (product_id VARCHAR(26) NOT NULL, part_number VARCHAR(100) NOT NULL, revision VARCHAR(40) NOT NULL, source VARCHAR(20) NOT NULL, source_version VARCHAR(80) DEFAULT NULL, effective_from DATE NOT NULL, effective_to DATE DEFAULT NULL, supersedes_id VARCHAR(26) DEFAULT NULL, status VARCHAR(20) NOT NULL, notes LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_part_number_revisions_product_status (product_id, status), UNIQUE INDEX uq_part_number_revision_product_number (product_id, part_number, revision), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql("ALTER TABLE inventory_part_number_revisions ADD active_revision_key VARCHAR(26) GENERATED ALWAYS AS (IF(status = 'active', product_id, NULL)) STORED, ADD UNIQUE INDEX uq_part_number_revisions_active (active_revision_key)");

        $this->addSql('CREATE TABLE inventory_part_instances (product_id VARCHAR(26) NOT NULL, serial VARCHAR(100) NOT NULL, current_revision_id VARCHAR(26) NOT NULL, condition_internal VARCHAR(20) NOT NULL, condition_commercial VARCHAR(20) NOT NULL, recondition_count INT NOT NULL DEFAULT 0, max_recondition_snapshot INT NOT NULL DEFAULT 5, failure_count INT NOT NULL DEFAULT 0, status VARCHAR(30) NOT NULL, current_location_id VARCHAR(26) DEFAULT NULL, current_terminal_assignment_id VARCHAR(26) DEFAULT NULL, source_part_instance_id VARCHAR(26) DEFAULT NULL, source_serialized_stock_id VARCHAR(26) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, removed_at DATETIME DEFAULT NULL, override_granted_at DATETIME DEFAULT NULL, override_granted_by VARCHAR(26) DEFAULT NULL, id VARCHAR(26) NOT NULL, INDEX idx_part_instances_product_status (product_id, status), UNIQUE INDEX uq_part_instances_serial (serial), UNIQUE INDEX uq_part_instances_source_stock (source_serialized_stock_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_part_lifecycle_events (part_instance_id VARCHAR(26) NOT NULL, part_number_revision_id VARCHAR(26) DEFAULT NULL, event_type VARCHAR(30) NOT NULL, from_status VARCHAR(30) DEFAULT NULL, to_status VARCHAR(30) DEFAULT NULL, terminal_assignment_id VARCHAR(26) DEFAULT NULL, module_path VARCHAR(255) DEFAULT NULL, position_code VARCHAR(60) DEFAULT NULL, ticket_id VARCHAR(26) DEFAULT NULL, repair_id VARCHAR(26) DEFAULT NULL, transformation_id VARCHAR(26) DEFAULT NULL, actor_id VARCHAR(26) NOT NULL, reason LONGTEXT DEFAULT NULL, evidence_ids JSON NOT NULL, occurred_at DATETIME NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_part_lifecycle_events_part_occurred (part_instance_id, occurred_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_part_installations (part_instance_id VARCHAR(26) DEFAULT NULL, terminal_assignment_id VARCHAR(26) NOT NULL, module_node_id VARCHAR(26) DEFAULT NULL, module_path VARCHAR(255) NOT NULL, position_code VARCHAR(60) DEFAULT NULL, part_number_revision_id VARCHAR(26) DEFAULT NULL, part_number_snapshot VARCHAR(100) DEFAULT NULL, part_serial_snapshot VARCHAR(100) DEFAULT NULL, source VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, installed_at DATETIME NOT NULL, installed_by VARCHAR(26) NOT NULL, ticket_id VARCHAR(26) DEFAULT NULL, removed_at DATETIME DEFAULT NULL, removed_by VARCHAR(26) DEFAULT NULL, removal_reason LONGTEXT DEFAULT NULL, evidence_ids JSON NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_part_installations_terminal_position (terminal_assignment_id, module_path, position_code), INDEX idx_part_installations_part (part_instance_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql("ALTER TABLE inventory_part_installations ADD active_installation_key VARCHAR(512) GENERATED ALWAYS AS (IF(removed_at IS NULL, CONCAT(terminal_assignment_id, ':', module_path, ':', COALESCE(position_code, '')), NULL)) STORED, ADD active_part_key VARCHAR(26) GENERATED ALWAYS AS (IF(removed_at IS NULL, part_instance_id, NULL)) STORED, ADD UNIQUE INDEX uq_part_installations_active_position (active_installation_key), ADD UNIQUE INDEX uq_part_installations_active_part (active_part_key)");

        $this->addSql('CREATE TABLE inventory_part_returns (part_instance_id VARCHAR(26) NOT NULL, ticket_id VARCHAR(26) DEFAULT NULL, terminal_assignment_id VARCHAR(26) DEFAULT NULL, reason VARCHAR(30) NOT NULL, diagnosis LONGTEXT DEFAULT NULL, received_at DATETIME NOT NULL, received_by VARCHAR(26) NOT NULL, destination VARCHAR(20) NOT NULL, destination_location_id VARCHAR(26) DEFAULT NULL, evidence_ids JSON NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_part_returns_part_received (part_instance_id, received_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_repair_policies (product_id VARCHAR(26) DEFAULT NULL, category VARCHAR(80) DEFAULT NULL, max_repairs INT NOT NULL DEFAULT 5, requires_approval_after INT DEFAULT NULL, active TINYINT NOT NULL DEFAULT 1, id VARCHAR(26) NOT NULL, INDEX idx_repair_policies_product (product_id), INDEX idx_repair_policies_category (category), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql("ALTER TABLE inventory_repair_policies ADD active_policy_key VARCHAR(100) GENERATED ALWAYS AS (IF(active = 1, COALESCE(product_id, CONCAT('category:', category)), NULL)) STORED, ADD UNIQUE INDEX uq_repair_policies_active (active_policy_key)");

        $this->addSql('ALTER TABLE nonserialized_stock ADD part_number_revision_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_nonserialized_stock_part_revision ON nonserialized_stock (part_number_revision_id)');

        $this->addSql('ALTER TABLE products ADD category VARCHAR(80) DEFAULT NULL, ADD default_repair_policy_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_products_default_repair_policy ON products (default_repair_policy_id)');

        $this->addSql('ALTER TABLE repairs ADD part_instance_id VARCHAR(26) DEFAULT NULL, ADD repair_number INT NOT NULL DEFAULT 1, ADD diagnosis LONGTEXT DEFAULT NULL, ADD actions LONGTEXT DEFAULT NULL, ADD tests LONGTEXT DEFAULT NULL, ADD result VARCHAR(20) NOT NULL DEFAULT \'pending\', ADD cost NUMERIC(12, 2) DEFAULT NULL, ADD approved_by VARCHAR(26) DEFAULT NULL, CHANGE serialized_stock_id serialized_stock_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_repairs_part_instance_id ON repairs (part_instance_id)');

        $this->addSql('ALTER TABLE stock_transformations ADD source_part_instance_id VARCHAR(26) DEFAULT NULL, ADD target_part_instance_id VARCHAR(26) DEFAULT NULL, ADD source_recondition_count INT NOT NULL DEFAULT 0, ADD target_recondition_count INT NOT NULL DEFAULT 0, ADD stock_out_movement_id VARCHAR(26) DEFAULT NULL, ADD stock_in_movement_id VARCHAR(26) DEFAULT NULL, ADD reason LONGTEXT DEFAULT NULL, ADD evidence_ids JSON DEFAULT NULL, CHANGE serialized_stock_id serialized_stock_id VARCHAR(26) DEFAULT NULL');
        $this->addSql('UPDATE stock_transformations SET evidence_ids = JSON_ARRAY() WHERE evidence_ids IS NULL');
        $this->addSql('UPDATE stock_transformations SET target_recondition_count = 1 WHERE target_recondition_count = 0');
        $this->addSql('ALTER TABLE stock_transformations MODIFY evidence_ids JSON NOT NULL');
        $this->addSql('CREATE INDEX idx_stock_transformations_source_part ON stock_transformations (source_part_instance_id)');
        $this->addSql('CREATE INDEX idx_stock_transformations_target_part ON stock_transformations (target_part_instance_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_stock_transformations_target_part ON stock_transformations');
        $this->addSql('DROP INDEX idx_stock_transformations_source_part ON stock_transformations');
        $this->addSql('ALTER TABLE stock_transformations DROP source_part_instance_id, DROP target_part_instance_id, DROP source_recondition_count, DROP target_recondition_count, DROP stock_out_movement_id, DROP stock_in_movement_id, DROP reason, DROP evidence_ids, CHANGE serialized_stock_id serialized_stock_id VARCHAR(26) NOT NULL');

        $this->addSql('DROP INDEX idx_repairs_part_instance_id ON repairs');
        $this->addSql('ALTER TABLE repairs DROP part_instance_id, DROP repair_number, DROP diagnosis, DROP actions, DROP tests, DROP result, DROP cost, DROP approved_by, CHANGE serialized_stock_id serialized_stock_id VARCHAR(26) NOT NULL');

        $this->addSql('DROP INDEX idx_products_default_repair_policy ON products');
        $this->addSql('ALTER TABLE products DROP category, DROP default_repair_policy_id');

        $this->addSql('DROP INDEX idx_nonserialized_stock_part_revision ON nonserialized_stock');
        $this->addSql('ALTER TABLE nonserialized_stock DROP part_number_revision_id');

        $this->addSql('DROP TABLE inventory_repair_policies');
        $this->addSql('DROP TABLE inventory_part_returns');
        $this->addSql('DROP TABLE inventory_part_installations');
        $this->addSql('DROP TABLE inventory_part_lifecycle_events');
        $this->addSql('DROP TABLE inventory_part_instances');
        $this->addSql('DROP TABLE inventory_part_number_revisions');
    }
}
