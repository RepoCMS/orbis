<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Spec 023 - Retire the legacy employee_special_periods table.
 *
 * The backfill runs in Version20261213100000. This migration only drops the
 * legacy table, guarded so it is safe on databases where it was already
 * removed manually.
 */
final class Version20261214100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop legacy employee_special_periods table after backfill';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('employee_special_periods')) {
            $this->addSql('DROP TABLE employee_special_periods');
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }
}
