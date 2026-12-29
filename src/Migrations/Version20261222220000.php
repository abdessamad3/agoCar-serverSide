<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222220000 extends AbstractMigration
{
    public function getDescription(): string{return 'Bind approved cash residual decisions to one immutable cash adjustment';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE cash_settlement_decision ADD entry_id INT DEFAULT NULL, ADD balance_before NUMERIC(10, 2) DEFAULT NULL, ADD balance_after NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE cash_settlement_decision ADD CONSTRAINT FK_11197D8BA364942 FOREIGN KEY (entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_11197D8BA364942 ON cash_settlement_decision (entry_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM cash_settlement_decision WHERE outcome='approve' OR entry_id IS NOT NULL OR balance_before IS NOT NULL OR balance_after IS NOT NULL)"), 'Refusing to discard cash settlement posting evidence.');
        $this->addSql('ALTER TABLE cash_settlement_decision DROP FOREIGN KEY FK_11197D8BA364942');$this->addSql('DROP INDEX UNIQ_11197D8BA364942 ON cash_settlement_decision');$this->addSql('ALTER TABLE cash_settlement_decision DROP entry_id, DROP balance_before, DROP balance_after');
    }
}
