<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain actual cancellation refunds and audited PDF copy requests. */
final class Version20261221184217 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add actual rental refund and receipt-delivery evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE refund_receipt_access (id INT AUTO_INCREMENT NOT NULL, refund_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, print_limit INT NOT NULL, extra_copy TINYINT(1) NOT NULL, reason VARCHAR(1000) DEFAULT NULL, requested_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_A60E490D189801D5 (refund_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE rental_refund (id INT AUTO_INCREMENT NOT NULL, cancellation_id INT NOT NULL, payment_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10, 2) NOT NULL, refunded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reason VARCHAR(1000) NOT NULL, receipt_number VARCHAR(80) NOT NULL, receipt_snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', UNIQUE INDEX UNIQ_6B02003FB0ADB74C (receipt_number), UNIQUE INDEX UNIQ_6B02003F1C92F001 (cancellation_id), UNIQUE INDEX UNIQ_6B02003F4C3A3BB (payment_id), UNIQUE INDEX UNIQ_6B02003FEB264CB8 (ledger_entry_id), INDEX IDX_6B02003F9B6B5FBA (account_id), UNIQUE INDEX uniq_rental_refund_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE refund_receipt_access ADD CONSTRAINT FK_A60E490D189801D5 FOREIGN KEY (refund_id) REFERENCES rental_refund (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_refund ADD CONSTRAINT FK_6B02003F1C92F001 FOREIGN KEY (cancellation_id) REFERENCES rental_cancellation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_refund ADD CONSTRAINT FK_6B02003F4C3A3BB FOREIGN KEY (payment_id) REFERENCES paiement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_refund ADD CONSTRAINT FK_6B02003FEB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_refund ADD CONSTRAINT FK_6B02003F9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_refund) OR EXISTS (SELECT 1 FROM refund_receipt_access)'), 'Refusing to discard actual refund or receipt-delivery evidence.');
        $this->addSql('ALTER TABLE refund_receipt_access DROP FOREIGN KEY FK_A60E490D189801D5');
        $this->addSql('ALTER TABLE rental_refund DROP FOREIGN KEY FK_6B02003F1C92F001');
        $this->addSql('ALTER TABLE rental_refund DROP FOREIGN KEY FK_6B02003F4C3A3BB');
        $this->addSql('ALTER TABLE rental_refund DROP FOREIGN KEY FK_6B02003FEB264CB8');
        $this->addSql('ALTER TABLE rental_refund DROP FOREIGN KEY FK_6B02003F9B6B5FBA');
        $this->addSql('DROP TABLE refund_receipt_access');
        $this->addSql('DROP TABLE rental_refund');
    }
}
