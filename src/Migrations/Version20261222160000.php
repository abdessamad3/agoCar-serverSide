<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222160000 extends AbstractMigration
{
    public function getDescription(): string { return 'Bind whole shared-bank opening corrections to one retained channel correction'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE shared_bank_opening_correction (id INT AUTO_INCREMENT NOT NULL, bank_id INT NOT NULL, correction_id INT NOT NULL, company_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, snapshot JSON NOT NULL COMMENT '(DC2Type:json)', INDEX IDX_7E41F0F811C8FB41 (bank_id), UNIQUE INDEX UNIQ_7E41F0F894AE086B (correction_id), UNIQUE INDEX uniq_shared_opening_version (bank_id, source_version), UNIQUE INDEX uniq_shared_opening_request (company_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE shared_bank_opening_correction ADD CONSTRAINT FK_7E41F0F811C8FB41 FOREIGN KEY (bank_id) REFERENCES shared_bank_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE shared_bank_opening_correction ADD CONSTRAINT FK_7E41F0F894AE086B FOREIGN KEY (correction_id) REFERENCES financial_opening_correction (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM shared_bank_opening_correction) OR EXISTS(SELECT 1 FROM financial_opening_correction c JOIN financial_account a ON a.id=c.account_id WHERE a.shared_bank_id IS NOT NULL)'), 'Refusing to discard shared opening or orphan channel correction evidence.');
        $this->addSql('DROP TABLE shared_bank_opening_correction');
    }
}
