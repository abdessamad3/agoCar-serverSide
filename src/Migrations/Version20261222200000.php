<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222200000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain manual cash counts and ledger period boundaries without posting settlements';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE cash_review (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, previous_review_id INT DEFAULT NULL, previous_entry_id INT NOT NULL, cutoff_entry_id INT NOT NULL, entry_count INT NOT NULL, entry_digest VARCHAR(64) NOT NULL, expected_amount NUMERIC(10, 2) NOT NULL, counted_amount NUMERIC(10, 2) NOT NULL, difference_amount NUMERIC(11, 2) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_4BA8D3BE9B6B5FBA (account_id), UNIQUE INDEX uniq_cash_review_version (account_id, source_version), UNIQUE INDEX uniq_cash_review_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE cash_review ADD CONSTRAINT FK_4BA8D3BE9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM cash_review)'), 'Refusing to discard retained cash review evidence.');$this->addSql('DROP TABLE cash_review');
    }
}
