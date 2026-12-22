<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222080000 extends AbstractMigration
{
    public function getDescription(): string {return 'Link optional actual bank fees, paid expense and ledger evidence to transfers';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE financial_account_transfer ADD bank_fee_expense_id INT DEFAULT NULL, ADD bank_fee_payment_id INT DEFAULT NULL, ADD bank_fee_entry_id INT DEFAULT NULL, ADD bank_fee_amount NUMERIC(10, 2) DEFAULT '0.00' NOT NULL");
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA3366A88293B FOREIGN KEY (bank_fee_expense_id) REFERENCES depense (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA3369DDE51FB FOREIGN KEY (bank_fee_payment_id) REFERENCES paiement_depense (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA3361890055E FOREIGN KEY (bank_fee_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_26BCA3366A88293B ON financial_account_transfer (bank_fee_expense_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_26BCA3369DDE51FB ON financial_account_transfer (bank_fee_payment_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_26BCA3361890055E ON financial_account_transfer (bank_fee_entry_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM financial_account_transfer WHERE bank_fee_amount<>0 OR bank_fee_expense_id IS NOT NULL OR bank_fee_payment_id IS NOT NULL OR bank_fee_entry_id IS NOT NULL) OR EXISTS(SELECT 1 FROM financial_account_entry WHERE kind='transfer_bank_fee')"),'Refusing to discard actual bank fee evidence.');
        $this->addSql('ALTER TABLE financial_account_transfer DROP FOREIGN KEY FK_26BCA3366A88293B');
        $this->addSql('ALTER TABLE financial_account_transfer DROP FOREIGN KEY FK_26BCA3369DDE51FB');
        $this->addSql('ALTER TABLE financial_account_transfer DROP FOREIGN KEY FK_26BCA3361890055E');
        $this->addSql('ALTER TABLE financial_account_transfer DROP bank_fee_expense_id, DROP bank_fee_payment_id, DROP bank_fee_entry_id, DROP bank_fee_amount');
    }
}
