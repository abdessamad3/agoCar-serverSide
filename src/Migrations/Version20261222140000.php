<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222140000 extends AbstractMigration
{
    public function getDescription(): string { return 'Freeze transfer destination agency and serialize company financial writes'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE financial_company_lock (company_id INT NOT NULL, PRIMARY KEY(company_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE financial_account_transfer ADD target_bureau_id INT DEFAULT NULL');
        $this->addSql('UPDATE financial_account_transfer SET target_bureau_id=bureau_id');
        $this->addSql('CREATE INDEX idx_transfer_target_agency ON financial_account_transfer (company_id, target_bureau_id)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT id FROM financial_account_transfer WHERE target_bureau_id IS NOT NULL AND target_bureau_id<>bureau_id LIMIT 1'), 'Refusing to discard cross-agency transfer attribution.');
        $this->addSql('DROP INDEX idx_transfer_target_agency ON financial_account_transfer');
        $this->addSql('ALTER TABLE financial_account_transfer DROP target_bureau_id');
        $this->addSql('DROP TABLE financial_company_lock');
    }
}
