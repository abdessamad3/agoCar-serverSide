<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retain scoped private vehicle gallery ownership and request evidence.
 */
final class Version20261231000708 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retain scoped private fleet image upload evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vehicle_image_record (id INT AUTO_INCREMENT NOT NULL, vehicle_id INT NOT NULL, original_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, original_name VARCHAR(255) NOT NULL, original_evidence JSON NOT NULL COMMENT \'(DC2Type:json)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_8DC12E2D545317D1 (vehicle_id), INDEX IDX_8DC12E2D108B7592 (original_id), INDEX idx_vehicle_image_source (vehicle_id, company_id), UNIQUE INDEX uniq_vehicle_image_request (company_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE vehicle_image_record ADD CONSTRAINT FK_8DC12E2D545317D1 FOREIGN KEY (vehicle_id) REFERENCES voiture (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_image_record ADD CONSTRAINT FK_8DC12E2D108B7592 FOREIGN KEY (original_id) REFERENCES stored_private_file (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_image_record)'), 'Refusing to discard retained private vehicle image evidence.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_image_record DROP FOREIGN KEY FK_8DC12E2D545317D1');
        $this->addSql('ALTER TABLE vehicle_image_record DROP FOREIGN KEY FK_8DC12E2D108B7592');
        $this->addSql('DROP TABLE vehicle_image_record');
    }
}
