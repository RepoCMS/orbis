<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add condition and notes to inventory entry items';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE inventory_entry_items ADD item_condition VARCHAR(20) NOT NULL DEFAULT 'good', ADD notes VARCHAR(500) DEFAULT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory_entry_items DROP item_condition, DROP notes');
    }
}
