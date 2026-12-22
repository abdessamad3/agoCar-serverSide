<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222060000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain ordered payment amount corrections and active evidence pointer';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_payment_correction (id INT AUTO_INCREMENT NOT NULL, receipt_id INT NOT NULL, previous_correction_id INT DEFAULT NULL, reservation_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, old_amount NUMERIC(10,2) NOT NULL, new_amount NUMERIC(10,2) NOT NULL, adjustment_amount NUMERIC(10,2) NOT NULL, paid_after_correction NUMERIC(10,2) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_AA2BE1129C6EE004 (previous_correction_id), UNIQUE INDEX UNIQ_AA2BE112EB264CB8 (ledger_entry_id), INDEX idx_payment_correction_receipt (receipt_id), INDEX idx_payment_correction_rental (reservation_id), INDEX idx_payment_correction_account (account_id), UNIQUE INDEX uniq_payment_correction_request (bureau_id,request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE1122B5CA896 FOREIGN KEY (receipt_id) REFERENCES rental_payment_receipt (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE1129C6EE004 FOREIGN KEY (previous_correction_id) REFERENCES rental_payment_correction (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE112B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE112EB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE1129B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD active_correction_id INT DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_11DB2E7F4AF4CCC9 ON rental_payment_receipt (active_correction_id)');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7F4AF4CCC9 FOREIGN KEY (active_correction_id) REFERENCES rental_payment_correction (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM rental_payment_correction) OR EXISTS(SELECT 1 FROM rental_payment_receipt WHERE active_correction_id IS NOT NULL)'), 'Refusing to discard payment corrections.');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7F4AF4CCC9');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP active_correction_id');
        $this->addSql('DROP TABLE rental_payment_correction');
    }
}
