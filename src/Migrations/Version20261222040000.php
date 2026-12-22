<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222040000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain actual credit refunds and controlled receipt delivery';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE customer_credit ADD refunded_amount NUMERIC(10, 2) DEFAULT \'0.00\' NOT NULL');
        $this->addSql('CREATE TABLE customer_credit_refund (id INT AUTO_INCREMENT NOT NULL, credit_id INT NOT NULL, payment_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, actor_user_id INT NOT NULL, credit_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10,2) NOT NULL, available_after_refund NUMERIC(10,2) NOT NULL, refunded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reason VARCHAR(1000) NOT NULL, receipt_number VARCHAR(80) NOT NULL, receipt_snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', INDEX idx_credit_refund_source (credit_id), INDEX idx_credit_refund_account (account_id), UNIQUE INDEX UNIQ_E7F853A4C3A3BB (payment_id), UNIQUE INDEX UNIQ_E7F853AEB264CB8 (ledger_entry_id), UNIQUE INDEX UNIQ_E7F853AB0ADB74C (receipt_number), UNIQUE INDEX uniq_credit_refund_request (bureau_id,request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE customer_credit_refund ADD CONSTRAINT FK_E7F853ACE062FF9 FOREIGN KEY (credit_id) REFERENCES customer_credit (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_refund ADD CONSTRAINT FK_E7F853A4C3A3BB FOREIGN KEY (payment_id) REFERENCES paiement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_refund ADD CONSTRAINT FK_E7F853AEB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_refund ADD CONSTRAINT FK_E7F853A9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('CREATE TABLE credit_refund_receipt_access (id INT AUTO_INCREMENT NOT NULL, refund_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, print_limit INT NOT NULL, extra_copy TINYINT(1) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, requested_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_E77A1E22189801D5 (refund_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE credit_refund_receipt_access ADD CONSTRAINT FK_E77A1E22189801D5 FOREIGN KEY (refund_id) REFERENCES customer_credit_refund (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM customer_credit_refund) OR EXISTS(SELECT 1 FROM credit_refund_receipt_access) OR EXISTS(SELECT 1 FROM customer_credit WHERE refunded_amount<>0)'), 'Refusing to discard credit refund history.');
        $this->addSql('DROP TABLE credit_refund_receipt_access');
        $this->addSql('DROP TABLE customer_credit_refund');
        $this->addSql('ALTER TABLE customer_credit DROP refunded_amount');
    }
}
