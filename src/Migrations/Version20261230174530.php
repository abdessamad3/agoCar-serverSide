<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve scoped upload limit settings.
 */
final class Version20261230174530 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Configure platform and company image/PDF upload limits';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE upload_limit_policy (id INT AUTO_INCREMENT NOT NULL, company_id INT DEFAULT NULL, scope_key VARCHAR(40) NOT NULL, max_image_bytes INT DEFAULT NULL, max_pdf_bytes INT DEFAULT NULL, version INT NOT NULL, actor_user_id INT NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_2A1C4BBE979B1AD6 (company_id), UNIQUE INDEX uniq_upload_limit_scope (scope_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE upload_limit_policy ADD CONSTRAINT FK_2A1C4BBE979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql("INSERT INTO upload_limit_policy (scope_key,company_id,max_image_bytes,max_pdf_bytes,version,actor_user_id,reason,recorded_at) VALUES ('platform',NULL,NULL,NULL,0,0,'Approved default upload limits',UTC_TIMESTAMP())");
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM upload_limit_policy WHERE scope_key<>'platform' OR version<>0 OR max_image_bytes IS NOT NULL OR max_pdf_bytes IS NOT NULL)"), 'Refusing to discard configured upload limits.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE upload_limit_policy DROP FOREIGN KEY FK_2A1C4BBE979B1AD6');
        $this->addSql('DROP TABLE upload_limit_policy');
    }
}
