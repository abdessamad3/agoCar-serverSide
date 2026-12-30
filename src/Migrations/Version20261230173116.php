<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve private bank document attribution.
 */
final class Version20261230173116 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record private financing documents and immutable scoped targets';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vehicle_bank_document (id INT AUTO_INCREMENT NOT NULL, financing_id INT NOT NULL, schedule_id INT DEFAULT NULL, payment_id INT DEFAULT NULL, closure_id INT DEFAULT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, target_type VARCHAR(16) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, stored_name VARCHAR(40) NOT NULL, original_name VARCHAR(255) NOT NULL, mime VARCHAR(32) NOT NULL, size INT NOT NULL, digest VARCHAR(64) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_BEF8CD3B5A22A6C9 (financing_id), INDEX IDX_BEF8CD3BA40BC2D5 (schedule_id), INDEX IDX_BEF8CD3B4C3A3BB (payment_id), INDEX IDX_BEF8CD3BFA43E9DA (closure_id), UNIQUE INDEX uniq_vehicle_bank_document_request (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE vehicle_bank_document ADD CONSTRAINT FK_BEF8CD3B5A22A6C9 FOREIGN KEY (financing_id) REFERENCES vehicle_bank_financing (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_document ADD CONSTRAINT FK_BEF8CD3BA40BC2D5 FOREIGN KEY (schedule_id) REFERENCES vehicle_bank_schedule_version (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_document ADD CONSTRAINT FK_BEF8CD3B4C3A3BB FOREIGN KEY (payment_id) REFERENCES vehicle_bank_payment (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_document ADD CONSTRAINT FK_BEF8CD3BFA43E9DA FOREIGN KEY (closure_id) REFERENCES vehicle_bank_closure (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_document)'), 'Refusing to discard private bank document attribution.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_document DROP FOREIGN KEY FK_BEF8CD3B5A22A6C9');
        $this->addSql('ALTER TABLE vehicle_bank_document DROP FOREIGN KEY FK_BEF8CD3BA40BC2D5');
        $this->addSql('ALTER TABLE vehicle_bank_document DROP FOREIGN KEY FK_BEF8CD3B4C3A3BB');
        $this->addSql('ALTER TABLE vehicle_bank_document DROP FOREIGN KEY FK_BEF8CD3BFA43E9DA');
        $this->addSql('DROP TABLE vehicle_bank_document');
    }
}
