<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222210000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain cash settlement requests and no-money rejection decisions';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE cash_settlement_request (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, review_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, review_version INT NOT NULL, cutoff_entry_id INT NOT NULL, amount NUMERIC(10, 2) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_E38EC7CD9B6B5FBA (account_id), UNIQUE INDEX UNIQ_E38EC7CD3E2E969B (review_id), UNIQUE INDEX uniq_cash_settlement_request_key (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql("CREATE TABLE cash_settlement_decision (id INT AUTO_INCREMENT NOT NULL, request_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, outcome VARCHAR(12) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', UNIQUE INDEX UNIQ_11197D8427EB8A5 (request_id), UNIQUE INDEX uniq_cash_settlement_decision_key (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE cash_settlement_request ADD CONSTRAINT FK_E38EC7CD9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cash_settlement_request ADD CONSTRAINT FK_E38EC7CD3E2E969B FOREIGN KEY (review_id) REFERENCES cash_review (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE cash_settlement_decision ADD CONSTRAINT FK_11197D8427EB8A5 FOREIGN KEY (request_id) REFERENCES cash_settlement_request (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM cash_settlement_request) OR EXISTS(SELECT 1 FROM cash_settlement_decision)'), 'Refusing to discard cash settlement request or decision evidence.');$this->addSql('DROP TABLE cash_settlement_decision');$this->addSql('DROP TABLE cash_settlement_request');
    }
}
