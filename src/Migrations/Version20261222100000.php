<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222100000 extends AbstractMigration
{
    public function getDescription(): string{return 'Retain account archive/reactivation history and current state version';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE financial_account_state_change (id INT AUTO_INCREMENT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, action VARCHAR(12) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_BD15BEDA9B6B5FBA (account_id), UNIQUE INDEX uniq_account_state_version (account_id, source_version), UNIQUE INDEX uniq_account_state_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE financial_account_state_change ADD CONSTRAINT FK_BD15BEDA9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account ADD archived_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', ADD state_version INT DEFAULT 1 NOT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM financial_account_state_change) OR EXISTS(SELECT 1 FROM financial_account WHERE archived_at IS NOT NULL OR state_version<>1)'),'Refusing to discard financial account archive/reactivation evidence.');
        $this->addSql('DROP TABLE financial_account_state_change');$this->addSql('ALTER TABLE financial_account DROP archived_at, DROP state_version');
    }
}
