<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222090000 extends AbstractMigration
{
    public function getDescription(): string{return 'Company expense VAT gate and retained expense recoverability assessments';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE company_vat_policy (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, enabled TINYINT(1) DEFAULT 0 NOT NULL, version INT NOT NULL, UNIQUE INDEX UNIQ_52734359979B1AD6 (company_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE expense_vat_assessment (id INT AUTO_INCREMENT NOT NULL, expense_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, version INT NOT NULL, policy_version INT NOT NULL, gross_amount NUMERIC(10, 2) NOT NULL, vat_amount NUMERIC(10, 2) NOT NULL, recoverable TINYINT(1) NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_7F51CD7EF395DB7B (expense_id), UNIQUE INDEX uniq_expense_vat_version (expense_id, version), UNIQUE INDEX uniq_expense_vat_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE company_vat_policy ADD CONSTRAINT FK_52734359979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE expense_vat_assessment ADD CONSTRAINT FK_7F51CD7EF395DB7B FOREIGN KEY (expense_id) REFERENCES depense (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM expense_vat_assessment) OR EXISTS(SELECT 1 FROM company_vat_policy)'),'Refusing to discard company VAT settings or expense classification history.');
        $this->addSql('DROP TABLE expense_vat_assessment');$this->addSql('DROP TABLE company_vat_policy');
    }
}
