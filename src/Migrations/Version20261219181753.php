<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Protect explicit memberships from legacy fallback and retain access-change history. */
final class Version20261219181753 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a sticky scoped-account boundary and append-only membership audit history';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE workspace_access_change (id INT AUTO_INCREMENT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, target_user_id INT NOT NULL, reason VARCHAR(1000) NOT NULL, before_state JSON NOT NULL COMMENT \'(DC2Type:json)\', after_state JSON NOT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_workspace_change_target (company_id, target_user_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE utilisateur ADD scoped_access_enabled TINYINT(1) DEFAULT 0 NOT NULL');
        // Actor 0 is the schema migration, not a tenant or platform user.
        $this->addSql("INSERT INTO workspace_access_change (actor_user_id, company_id, target_user_id, reason, before_state, after_state, created_at)
            SELECT 0, m.company_id, u.id, 'Migration: protect an existing explicit workspace membership',
                JSON_OBJECT('scopedAccessEnabled', 0), JSON_OBJECT('scopedAccessEnabled', 1, 'source', 'migration'), NOW()
            FROM company_membership m INNER JOIN utilisateur u ON u.id = m.utilisateur_id
            WHERE u.scoped_access_enabled = 0");
        $this->addSql('UPDATE utilisateur u SET scoped_access_enabled = 1 WHERE EXISTS (SELECT 1 FROM company_membership m WHERE m.utilisateur_id = u.id)');
        $this->addSql("INSERT INTO workspace_access_change (actor_user_id, company_id, target_user_id, reason, before_state, after_state, created_at)
            SELECT 0, 0, id, 'Migration: isolate platform administration from legacy tenant access',
                JSON_OBJECT('scopedAccessEnabled', 0), JSON_OBJECT('scopedAccessEnabled', 1, 'source', 'migration'), NOW()
            FROM utilisateur WHERE scoped_access_enabled = 0 AND JSON_CONTAINS(roles, JSON_QUOTE('ROLE_PLATFORM_ADMIN')) = 1");
        $this->addSql("UPDATE utilisateur SET scoped_access_enabled = 1 WHERE JSON_CONTAINS(roles, JSON_QUOTE('ROLE_PLATFORM_ADMIN')) = 1");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM workspace_access_change') > 0
            || (int) $this->connection->fetchOne('SELECT COUNT(*) FROM utilisateur WHERE scoped_access_enabled = 1') > 0,
            'Refusing to erase access history or restore legacy global privileges.');
        $this->addSql('DROP TABLE workspace_access_change');
        $this->addSql('ALTER TABLE utilisateur DROP scoped_access_enabled');
    }
}
