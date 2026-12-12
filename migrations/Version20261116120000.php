<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261116120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add model BOM, part compatibility and repair templates';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_model_bom_lines (scope_type VARCHAR(20) NOT NULL, atm_model_id VARCHAR(26) DEFAULT NULL, model_family VARCHAR(80) DEFAULT NULL, module_type VARCHAR(40) DEFAULT NULL, module_node_id VARCHAR(26) DEFAULT NULL, module_path VARCHAR(255) DEFAULT NULL, position_code VARCHAR(60) DEFAULT NULL, part_product_id VARCHAR(26) NOT NULL, part_label VARCHAR(255) DEFAULT NULL, quantity INT NOT NULL, optional TINYINT NOT NULL DEFAULT 0, consumable TINYINT NOT NULL DEFAULT 0, effective_from DATE NOT NULL, effective_to DATE DEFAULT NULL, source VARCHAR(20) NOT NULL, source_version VARCHAR(80) DEFAULT NULL, source_page INT DEFAULT NULL, active TINYINT NOT NULL DEFAULT 1, id VARCHAR(26) NOT NULL, INDEX idx_bom_effective (active, effective_from, effective_to), INDEX idx_bom_model (atm_model_id), INDEX idx_bom_module (module_type, module_node_id), INDEX idx_bom_part (part_product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_part_compatibilities (part_product_id VARCHAR(26) NOT NULL, compatible_product_id VARCHAR(26) NOT NULL, relation VARCHAR(20) NOT NULL, notes LONGTEXT DEFAULT NULL, active TINYINT NOT NULL DEFAULT 1, id VARCHAR(26) NOT NULL, INDEX idx_part_compatibility_product (part_product_id, active), INDEX idx_part_compatibility_target (compatible_product_id, active), UNIQUE INDEX uq_part_compatibility_pair (part_product_id, compatible_product_id, relation), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_repair_templates (code VARCHAR(60) NOT NULL, name VARCHAR(120) NOT NULL, applies_to_product_id VARCHAR(26) DEFAULT NULL, applies_to_model_id VARCHAR(26) DEFAULT NULL, module_type VARCHAR(40) DEFAULT NULL, diagnosis_code VARCHAR(60) DEFAULT NULL, active TINYINT NOT NULL DEFAULT 1, id VARCHAR(26) NOT NULL, INDEX idx_repair_template_product (applies_to_product_id, active), INDEX idx_repair_template_model (applies_to_model_id, active), UNIQUE INDEX uq_repair_template_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        $this->addSql('CREATE TABLE inventory_repair_suggested_parts (repair_template_id VARCHAR(26) NOT NULL, bom_line_id VARCHAR(26) DEFAULT NULL, product_id VARCHAR(26) NOT NULL, role VARCHAR(20) NOT NULL, quantity INT NOT NULL, notes LONGTEXT DEFAULT NULL, display_order INT NOT NULL, id VARCHAR(26) NOT NULL, INDEX idx_repair_suggested_template (repair_template_id, display_order), INDEX idx_repair_suggested_product (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inventory_repair_suggested_parts');
        $this->addSql('DROP TABLE inventory_repair_templates');
        $this->addSql('DROP TABLE inventory_part_compatibilities');
        $this->addSql('DROP TABLE inventory_model_bom_lines');
    }
}
