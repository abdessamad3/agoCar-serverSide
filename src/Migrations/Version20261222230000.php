<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222230000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain atomic linked cash settlement corrections and receipt allocations';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE cash_settlement_correction (id INT AUTO_INCREMENT NOT NULL, settlement_id INT NOT NULL, account_id INT NOT NULL, entry_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, reviewed_plan JSON NOT NULL COMMENT '(DC2Type:json)', recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_916E3673C2B9C425 (settlement_id), INDEX IDX_916E36739B6B5FBA (account_id), UNIQUE INDEX UNIQ_916E3673BA364942 (entry_id), UNIQUE INDEX uniq_cash_correction_key (bureau_id, request_key), UNIQUE INDEX uniq_cash_correction_version (settlement_id, source_version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE cash_settlement_correction ADD CONSTRAINT FK_916E3673C2B9C425 FOREIGN KEY (settlement_id) REFERENCES cash_settlement_request (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cash_settlement_correction ADD CONSTRAINT FK_916E36739B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cash_settlement_correction ADD CONSTRAINT FK_916E3673BA364942 FOREIGN KEY (entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_payment_correction ADD cash_correction_id INT DEFAULT NULL, ADD settlement_portion NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE rental_payment_correction ADD CONSTRAINT FK_AA2BE112F49F93F FOREIGN KEY (cash_correction_id) REFERENCES cash_settlement_correction (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_AA2BE112F49F93F ON rental_payment_correction (cash_correction_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_cash_correction_receipt ON rental_payment_correction (cash_correction_id, receipt_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM cash_settlement_correction) OR EXISTS(SELECT 1 FROM rental_payment_correction WHERE cash_correction_id IS NOT NULL OR settlement_portion IS NOT NULL)'), 'Refusing to discard linked cash correction evidence.');
        $this->addSql('ALTER TABLE rental_payment_correction DROP FOREIGN KEY FK_AA2BE112F49F93F');
        $this->addSql('DROP INDEX uniq_cash_correction_receipt ON rental_payment_correction');
        $this->addSql('DROP INDEX IDX_AA2BE112F49F93F ON rental_payment_correction');
        $this->addSql('ALTER TABLE rental_payment_correction DROP cash_correction_id, DROP settlement_portion');
        $this->addSql('DROP TABLE cash_settlement_correction');
    }
}
