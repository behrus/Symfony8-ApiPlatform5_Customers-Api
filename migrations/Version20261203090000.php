<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An employee can be deactivated (deactivated_at) and remembers the admin who created him (created_by_id).
 * When the creator is deleted, the database sets created_by_id to NULL; his employees stay.
 */
final class Version20261203090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add employee.deactivated_at and employee.created_by_id (ON DELETE SET NULL)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE employee ADD deactivated_at DATETIME DEFAULT NULL, ADD created_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE employee ADD CONSTRAINT FK_5D9F75A1B03A8386 FOREIGN KEY (created_by_id) REFERENCES employee (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_5D9F75A1B03A8386 ON employee (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE employee DROP FOREIGN KEY FK_5D9F75A1B03A8386');
        $this->addSql('DROP INDEX IDX_5D9F75A1B03A8386 ON employee');
        $this->addSql('ALTER TABLE employee DROP deactivated_at, DROP created_by_id');
    }
}
