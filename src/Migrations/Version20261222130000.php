<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222130000 extends AbstractMigration
{
    public function getDescription(): string { return 'Company shared banks, explicit full-visibility grants and agency movement channels'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE shared_bank_account (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, definition JSON NOT NULL COMMENT '(DC2Type:json)', actor_user_id INT NOT NULL, created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_BFCA63E0979B1AD6 (company_id), UNIQUE INDEX uniq_shared_bank_request (company_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('CREATE TABLE shared_bank_access (id INT AUTO_INCREMENT NOT NULL, bank_id INT NOT NULL, membership_id INT NOT NULL, enabled TINYINT(1) NOT NULL, version INT NOT NULL, INDEX IDX_2DA3C8E811C8FB41 (bank_id), INDEX IDX_2DA3C8E81FB354CD (membership_id), UNIQUE INDEX uniq_shared_bank_member (bank_id, membership_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE shared_bank_account ADD CONSTRAINT FK_BFCA63E0979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE shared_bank_access ADD CONSTRAINT FK_2DA3C8E811C8FB41 FOREIGN KEY (bank_id) REFERENCES shared_bank_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE shared_bank_access ADD CONSTRAINT FK_2DA3C8E81FB354CD FOREIGN KEY (membership_id) REFERENCES company_membership (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account ADD shared_bank_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE financial_account ADD CONSTRAINT FK_2FF514CE301FF7F6 FOREIGN KEY (shared_bank_id) REFERENCES shared_bank_account (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_2FF514CE301FF7F6 ON financial_account (shared_bank_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM shared_bank_account) OR EXISTS(SELECT 1 FROM shared_bank_access) OR EXISTS(SELECT 1 FROM financial_account WHERE shared_bank_id IS NOT NULL)'), 'Refusing to discard shared bank history or visibility grants.');
        $this->addSql('ALTER TABLE financial_account DROP FOREIGN KEY FK_2FF514CE301FF7F6');$this->addSql('ALTER TABLE financial_account DROP shared_bank_id');$this->addSql('DROP TABLE shared_bank_access');$this->addSql('DROP TABLE shared_bank_account');
    }
}
