<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain each scoped actual collection and its rental/account allocation exactly once. */
final class Version20261221174007 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add scoped rental payment and ledger allocation evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_payment_receipt (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, payment_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, accepted_price_id INT NOT NULL, confirmation_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10, 2) NOT NULL, outstanding_after_payment NUMERIC(10, 2) NOT NULL, received_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reason VARCHAR(1000) NOT NULL, INDEX IDX_11DB2E7FB83297E7 (reservation_id), UNIQUE INDEX UNIQ_11DB2E7F4C3A3BB (payment_id), UNIQUE INDEX UNIQ_11DB2E7FEB264CB8 (ledger_entry_id), INDEX IDX_11DB2E7F9B6B5FBA (account_id), INDEX IDX_11DB2E7FCF2540D (accepted_price_id), INDEX IDX_11DB2E7F6BACE54E (confirmation_id), UNIQUE INDEX uniq_rental_payment_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7FB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7F4C3A3BB FOREIGN KEY (payment_id) REFERENCES paiement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7FEB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7F9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7FCF2540D FOREIGN KEY (accepted_price_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_receipt ADD CONSTRAINT FK_11DB2E7F6BACE54E FOREIGN KEY (confirmation_id) REFERENCES rental_confirmation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_payment_receipt)'), 'Refusing to discard actual collection or allocation evidence.');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7FB83297E7');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7F4C3A3BB');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7FEB264CB8');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7F9B6B5FBA');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7FCF2540D');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP FOREIGN KEY FK_11DB2E7F6BACE54E');
        $this->addSql('DROP TABLE rental_payment_receipt');
    }
}
