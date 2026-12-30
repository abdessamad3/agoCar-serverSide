<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retain immutable private original/display image links and evidence.
 */
final class Version20261230232655 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Preserve protected original and generated display image evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE private_image_display (id INT AUTO_INCREMENT NOT NULL, original_id INT NOT NULL, display_id INT NOT NULL, original_evidence JSON NOT NULL COMMENT \'(DC2Type:json)\', display_evidence JSON NOT NULL COMMENT \'(DC2Type:json)\', width INT NOT NULL, height INT NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_779939FB108B7592 (original_id), INDEX IDX_779939FB51A2DF33 (display_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE private_image_display ADD CONSTRAINT FK_779939FB108B7592 FOREIGN KEY (original_id) REFERENCES stored_private_file (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE private_image_display ADD CONSTRAINT FK_779939FB51A2DF33 FOREIGN KEY (display_id) REFERENCES stored_private_file (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM private_image_display)'), 'Refusing to discard retained private display image evidence.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE private_image_display DROP FOREIGN KEY FK_779939FB108B7592');
        $this->addSql('ALTER TABLE private_image_display DROP FOREIGN KEY FK_779939FB51A2DF33');
        $this->addSql('DROP TABLE private_image_display');
    }
}
