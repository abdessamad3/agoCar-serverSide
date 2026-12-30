<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve versioned platform backup configuration.
 */
final class Version20261230184717 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configure approved platform backup retention and retry defaults';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE backup_policy (id INT AUTO_INCREMENT NOT NULL, scope_key VARCHAR(20) NOT NULL, settings JSON NOT NULL COMMENT \'(DC2Type:json)\', version INT NOT NULL, actor_user_id INT NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX uniq_backup_policy_scope (scope_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql("INSERT INTO backup_policy (scope_key,settings,version,actor_user_id,reason,recorded_at) VALUES ('platform','[]',0,0,'Approved backup defaults',UTC_TIMESTAMP())");
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM backup_policy WHERE version<>0 OR scope_key<>'platform')"), 'Refusing to discard configured backup settings.');
        $this->addSql('DROP TABLE backup_policy');
    }
}
