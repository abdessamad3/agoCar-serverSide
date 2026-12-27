<?php
declare(strict_types=1);
namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Retain append-only opening amount corrections and their ledger differences'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE financial_opening_correction (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, entry_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, old_amount NUMERIC(10, 2) NOT NULL, new_amount NUMERIC(10, 2) NOT NULL, adjustment_amount NUMERIC(10, 2) NOT NULL, corrected_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_6036713A9B6B5FBA (account_id), UNIQUE INDEX UNIQ_6036713ABA364942 (entry_id), UNIQUE INDEX uniq_opening_correction_version (account_id, source_version), UNIQUE INDEX uniq_opening_correction_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE financial_opening_correction ADD CONSTRAINT FK_6036713A9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_opening_correction ADD CONSTRAINT FK_6036713ABA364942 FOREIGN KEY (entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM financial_opening_correction) OR EXISTS(SELECT 1 FROM financial_account_entry WHERE kind='opening_correction')"), 'Refusing to discard retained opening correction evidence.');
        $this->addSql('DROP TABLE financial_opening_correction');
    }
}
