<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve scoped actual bank repayment evidence.
 */
final class Version20261230135632 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record immutable actual vehicle bank payouts and ledger links';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE vehicle_bank_payment (id INT AUTO_INCREMENT NOT NULL, financing_id INT NOT NULL, source_schedule_id INT NOT NULL, account_id INT NOT NULL, entry_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, sequence_number INT NOT NULL, actor_user_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, amount NUMERIC(10, 2) NOT NULL, paid_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', reviewed_proposal JSON NOT NULL COMMENT \'(DC2Type:json)\', INDEX IDX_FA5403D75A22A6C9 (financing_id), INDEX IDX_FA5403D798749275 (source_schedule_id), INDEX IDX_FA5403D79B6B5FBA (account_id), UNIQUE INDEX UNIQ_FA5403D7BA364942 (entry_id), UNIQUE INDEX uniq_vehicle_bank_payment_key (company_id, bureau_id, request_key), UNIQUE INDEX uniq_vehicle_bank_payment_sequence (financing_id, sequence_number), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE vehicle_bank_payment ADD CONSTRAINT FK_FA5403D75A22A6C9 FOREIGN KEY (financing_id) REFERENCES vehicle_bank_financing (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_payment ADD CONSTRAINT FK_FA5403D798749275 FOREIGN KEY (source_schedule_id) REFERENCES vehicle_bank_schedule_version (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_payment ADD CONSTRAINT FK_FA5403D79B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE vehicle_bank_payment ADD CONSTRAINT FK_FA5403D7BA364942 FOREIGN KEY (entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_payment)'), 'Refusing to discard actual bank repayment evidence.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_payment DROP FOREIGN KEY FK_FA5403D75A22A6C9');
        $this->addSql('ALTER TABLE vehicle_bank_payment DROP FOREIGN KEY FK_FA5403D798749275');
        $this->addSql('ALTER TABLE vehicle_bank_payment DROP FOREIGN KEY FK_FA5403D79B6B5FBA');
        $this->addSql('ALTER TABLE vehicle_bank_payment DROP FOREIGN KEY FK_FA5403D7BA364942');
        $this->addSql('DROP TABLE vehicle_bank_payment');
    }
}
