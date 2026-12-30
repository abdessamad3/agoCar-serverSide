<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve deduplicated platform storage warning state.
 */
final class Version20261230181519 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist private-volume warning episodes and serialized monitor state';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE platform_storage_alert (id INT AUTO_INCREMENT NOT NULL, scope_key VARCHAR(80) NOT NULL, kind VARCHAR(40) NOT NULL, active TINYINT(1) NOT NULL, episode INT NOT NULL, payload JSON NOT NULL COMMENT \'(DC2Type:json)\', observed_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX uniq_platform_storage_alert_scope (scope_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql("INSERT INTO platform_storage_alert (scope_key,kind,active,episode,payload,observed_at) VALUES ('probe','storage_probe_failure',0,0,'[]',NULL)");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM platform_storage_alert WHERE episode>0)"), 'Refusing to discard delivered storage alerts.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE platform_storage_alert');
    }
}
