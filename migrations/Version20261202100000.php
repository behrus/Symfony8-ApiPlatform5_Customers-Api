<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Renames the user to employee: table, foreign key column, and the role in the stored roles.
 *
 * Written by hand on purpose: Doctrine would drop the table `user` and create a new empty `employee`,
 * and every row and every token would be lost. MySQL does not roll back DDL, so the data change comes last.
 */
final class Version20261202100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the table user to employee, api_token.user_id to employee_id and ROLE_USER to ROLE_EMPLOYEE';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_7BA2F5EBA76ED395');
        $this->addSql('ALTER TABLE api_token RENAME INDEX IDX_7BA2F5EBA76ED395 TO IDX_7BA2F5EB8C03F15C');
        $this->addSql('ALTER TABLE api_token CHANGE user_id employee_id INT NOT NULL');
        $this->addSql('RENAME TABLE `user` TO employee');
        $this->addSql('ALTER TABLE api_token ADD CONSTRAINT FK_7BA2F5EB8C03F15C FOREIGN KEY (employee_id) REFERENCES employee (id)');
        $this->addSql("UPDATE employee SET roles = REPLACE(roles, '\"ROLE_USER\"', '\"ROLE_EMPLOYEE\"')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_7BA2F5EB8C03F15C');
        $this->addSql('ALTER TABLE api_token RENAME INDEX IDX_7BA2F5EB8C03F15C TO IDX_7BA2F5EBA76ED395');
        $this->addSql('ALTER TABLE api_token CHANGE employee_id user_id INT NOT NULL');
        $this->addSql('RENAME TABLE employee TO `user`');
        $this->addSql('ALTER TABLE api_token ADD CONSTRAINT FK_7BA2F5EBA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id)');
        $this->addSql("UPDATE `user` SET roles = REPLACE(roles, '\"ROLE_EMPLOYEE\"', '\"ROLE_USER\"')");
    }
}
