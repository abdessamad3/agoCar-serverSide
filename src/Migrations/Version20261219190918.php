<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Permanently retire legacy authority once scoped authorization is present. */
final class Version20261219190918 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a one-way workspace-mode latch and index its activation markers';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE workspace_mode_state (id INT NOT NULL, enabled TINYINT(1) DEFAULT 0 NOT NULL, activated_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE INDEX idx_user_workspace_boundary ON utilisateur (scoped_access_enabled)');
        $this->addSql('INSERT INTO workspace_mode_state (id, enabled, activated_at) VALUES (1, 0, NULL)');
        $this->addSql('UPDATE workspace_mode_state SET enabled = 1, activated_at = CURRENT_TIMESTAMP() WHERE id = 1 AND (EXISTS (SELECT 1 FROM utilisateur WHERE scoped_access_enabled = 1) OR EXISTS (SELECT 1 FROM company_membership) OR EXISTS (SELECT 1 FROM workspace_access_change))');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT enabled FROM workspace_mode_state WHERE id = 1')
            || (bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM utilisateur WHERE scoped_access_enabled = 1) OR EXISTS (SELECT 1 FROM company_membership) OR EXISTS (SELECT 1 FROM workspace_access_change)'),
            'Refusing to reopen legacy global access after workspace activation.');
        $this->addSql('DROP TABLE workspace_mode_state');
        $this->addSql('DROP INDEX idx_user_workspace_boundary ON utilisateur');
    }
}
