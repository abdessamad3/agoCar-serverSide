<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Keep platform storage warnings outside all legacy/tenant notification feeds.
 */
final class Version20261230182116 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Isolate platform storage notification recipients and read state';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE platform_storage_notification (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, source_id INT NOT NULL, read_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', notified_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_C99F4596A76ED395 (user_id), INDEX IDX_C99F4596953C1C61 (source_id), UNIQUE INDEX uniq_platform_storage_recipient (user_id, source_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE platform_storage_notification ADD CONSTRAINT FK_C99F4596A76ED395 FOREIGN KEY (user_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE platform_storage_notification ADD CONSTRAINT FK_C99F4596953C1C61 FOREIGN KEY (source_id) REFERENCES platform_storage_alert (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM platform_storage_notification)'), 'Refusing to discard private platform storage notifications.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE platform_storage_notification DROP FOREIGN KEY FK_C99F4596A76ED395');
        $this->addSql('ALTER TABLE platform_storage_notification DROP FOREIGN KEY FK_C99F4596953C1C61');
        $this->addSql('DROP TABLE platform_storage_notification');
    }
}
