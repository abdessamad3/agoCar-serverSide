<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain original receipt credit and versioned actual-excess corrections. */
final class Version20261230074409 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retain immutable excess corrections and source credit capacity adjustments';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE excess_payment_correction (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, receipt_id INT NOT NULL, credit_id INT NOT NULL, account_id INT NOT NULL, ledger_entry_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, credit_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, old_amount NUMERIC(10, 2) NOT NULL, new_amount NUMERIC(10, 2) NOT NULL, old_credit_amount NUMERIC(10, 2) NOT NULL, new_credit_amount NUMERIC(10, 2) NOT NULL, adjustment_amount NUMERIC(10, 2) NOT NULL, available_after_correction NUMERIC(10, 2) NOT NULL, request_snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', reviewed_proposal JSON NOT NULL COMMENT \'(DC2Type:json)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_6F196C5AB83297E7 (reservation_id), INDEX IDX_6F196C5A2B5CA896 (receipt_id), INDEX IDX_6F196C5ACE062FF9 (credit_id), INDEX IDX_6F196C5A9B6B5FBA (account_id), UNIQUE INDEX UNIQ_6F196C5AEB264CB8 (ledger_entry_id), UNIQUE INDEX uniq_excess_correction_key (company_id, bureau_id, request_key), UNIQUE INDEX uniq_excess_correction_source (receipt_id, source_version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE excess_payment_correction ADD CONSTRAINT FK_6F196C5AB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE excess_payment_correction ADD CONSTRAINT FK_6F196C5A2B5CA896 FOREIGN KEY (receipt_id) REFERENCES rental_payment_receipt (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE excess_payment_correction ADD CONSTRAINT FK_6F196C5ACE062FF9 FOREIGN KEY (credit_id) REFERENCES customer_credit (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE excess_payment_correction ADD CONSTRAINT FK_6F196C5A9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE excess_payment_correction ADD CONSTRAINT FK_6F196C5AEB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit ADD amount_adjustment NUMERIC(10, 2) DEFAULT \'0.00\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM excess_payment_correction)')||(bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM customer_credit WHERE amount_adjustment<>0)'), 'Refusing to discard actual excess correction evidence or adjusted credit.');
        $this->addSql('ALTER TABLE excess_payment_correction DROP FOREIGN KEY FK_6F196C5AB83297E7');
        $this->addSql('ALTER TABLE excess_payment_correction DROP FOREIGN KEY FK_6F196C5A2B5CA896');
        $this->addSql('ALTER TABLE excess_payment_correction DROP FOREIGN KEY FK_6F196C5ACE062FF9');
        $this->addSql('ALTER TABLE excess_payment_correction DROP FOREIGN KEY FK_6F196C5A9B6B5FBA');
        $this->addSql('ALTER TABLE excess_payment_correction DROP FOREIGN KEY FK_6F196C5AEB264CB8');
        $this->addSql('DROP TABLE excess_payment_correction');
        $this->addSql('ALTER TABLE customer_credit DROP amount_adjustment');
    }
}
