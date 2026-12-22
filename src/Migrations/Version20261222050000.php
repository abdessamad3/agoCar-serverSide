<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222050000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain full mistaken rental payment void evidence';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_payment_void (id INT AUTO_INCREMENT NOT NULL, receipt_id INT NOT NULL, reservation_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, amount NUMERIC(10,2) NOT NULL, paid_after_void NUMERIC(10,2) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_17EF7DA72B5CA896 (receipt_id), UNIQUE INDEX UNIQ_17EF7DA7EB264CB8 (ledger_entry_id), INDEX idx_payment_void_rental (reservation_id), INDEX idx_payment_void_account (account_id), UNIQUE INDEX uniq_payment_void_request (bureau_id,request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA72B5CA896 FOREIGN KEY (receipt_id) REFERENCES rental_payment_receipt (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA7B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA7EB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_void ADD CONSTRAINT FK_17EF7DA79B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM rental_payment_void) OR EXISTS(SELECT 1 FROM rental_payment_receipt r JOIN paiement p ON p.id=r.payment_id WHERE p.statut='annulee')"), 'Refusing to discard payment void history.');
        $this->addSql('DROP TABLE rental_payment_void');
    }
}
