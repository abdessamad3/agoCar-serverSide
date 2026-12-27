<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string { return 'Retain whole shared-bank archive/reactivation evidence with channel state links'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE shared_bank_state_change (id INT AUTO_INCREMENT NOT NULL, bank_id INT NOT NULL, company_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, action VARCHAR(12) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, channel_state_ids JSON NOT NULL COMMENT '(DC2Type:json)', recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_6607E8ED11C8FB41 (bank_id), UNIQUE INDEX uniq_shared_bank_state_version (bank_id, source_version), UNIQUE INDEX uniq_shared_bank_state_request (company_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE shared_bank_state_change ADD CONSTRAINT FK_6607E8ED11C8FB41 FOREIGN KEY (bank_id) REFERENCES shared_bank_account (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM shared_bank_state_change) OR EXISTS(SELECT 1 FROM financial_account_state_change s JOIN financial_account a ON a.id=s.account_id WHERE a.shared_bank_id IS NOT NULL)'), 'Refusing to discard whole-bank or orphan shared-channel state evidence.');
        $this->addSql('DROP TABLE shared_bank_state_change');
    }
}
