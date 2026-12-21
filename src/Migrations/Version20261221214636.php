<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain approved-fee collections and their reconciled collected-amount projection. */
final class Version20261221214636 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add cancellation fee collection evidence and balance projection';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE cancellation_fee_payment (id INT AUTO_INCREMENT NOT NULL, decision_id INT NOT NULL, payment_id INT NOT NULL, ledger_entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10, 2) NOT NULL, outstanding_after_collection NUMERIC(10, 2) NOT NULL, received_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reason VARCHAR(1000) NOT NULL, INDEX IDX_14D65058BDEE7539 (decision_id), UNIQUE INDEX UNIQ_14D650584C3A3BB (payment_id), UNIQUE INDEX UNIQ_14D65058EB264CB8 (ledger_entry_id), INDEX IDX_14D650589B6B5FBA (account_id), UNIQUE INDEX uniq_fee_payment_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE cancellation_fee_payment ADD CONSTRAINT FK_14D65058BDEE7539 FOREIGN KEY (decision_id) REFERENCES rental_cancellation_fee_decision (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cancellation_fee_payment ADD CONSTRAINT FK_14D650584C3A3BB FOREIGN KEY (payment_id) REFERENCES paiement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cancellation_fee_payment ADD CONSTRAINT FK_14D65058EB264CB8 FOREIGN KEY (ledger_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cancellation_fee_payment ADD CONSTRAINT FK_14D650589B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_cancellation_fee_decision ADD collected_amount NUMERIC(10, 2) DEFAULT \'0.00\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM cancellation_fee_payment) OR EXISTS (SELECT 1 FROM rental_cancellation_fee_decision WHERE collected_amount<>0)'), 'Refusing to discard fee collection evidence or balances.');
        $this->addSql('ALTER TABLE cancellation_fee_payment DROP FOREIGN KEY FK_14D65058BDEE7539');
        $this->addSql('ALTER TABLE cancellation_fee_payment DROP FOREIGN KEY FK_14D650584C3A3BB');
        $this->addSql('ALTER TABLE cancellation_fee_payment DROP FOREIGN KEY FK_14D65058EB264CB8');
        $this->addSql('ALTER TABLE cancellation_fee_payment DROP FOREIGN KEY FK_14D650589B6B5FBA');
        $this->addSql('DROP TABLE cancellation_fee_payment');
        $this->addSql('ALTER TABLE rental_cancellation_fee_decision DROP collected_amount');
    }
}
