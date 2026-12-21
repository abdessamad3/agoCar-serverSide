<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Agency-owned manual cash/bank accounts with retained opening ledger evidence. */
final class Version20261221164047 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add agency financial accounts and opening ledger evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE financial_account (id INT AUTO_INCREMENT NOT NULL, bureau_id INT NOT NULL, company_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, name VARCHAR(100) NOT NULL, kind VARCHAR(10) NOT NULL, opening_amount NUMERIC(10, 2) NOT NULL, opened_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', opening_reason VARCHAR(1000) NOT NULL, actor_user_id INT NOT NULL, created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_2FF514CE32516FE2 (bureau_id), UNIQUE INDEX uniq_financial_account_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE financial_account_entry (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, entry_key VARCHAR(80) NOT NULL, kind VARCHAR(30) NOT NULL, amount NUMERIC(10, 2) NOT NULL, occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', actor_user_id INT NOT NULL, reason VARCHAR(1000) NOT NULL, INDEX IDX_9D32D8229B6B5FBA (account_id), UNIQUE INDEX uniq_financial_entry_key (account_id, entry_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE financial_account ADD CONSTRAINT FK_2FF514CE32516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_entry ADD CONSTRAINT FK_9D32D8229B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM financial_account) OR EXISTS (SELECT 1 FROM financial_account_entry)'), 'Refusing to discard financial account or opening evidence.');
        $this->addSql('ALTER TABLE financial_account DROP FOREIGN KEY FK_2FF514CE32516FE2');
        $this->addSql('ALTER TABLE financial_account_entry DROP FOREIGN KEY FK_9D32D8229B6B5FBA');
        $this->addSql('DROP TABLE financial_account');
        $this->addSql('DROP TABLE financial_account_entry');
    }
}
