<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261222110000 extends AbstractMigration
{
    public function getDescription(): string{return 'Scope suppliers and retain expense definitions and actual supplier payment evidence';}
    public function isTransactional(): bool{return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE expense_payment_receipt (id INT AUTO_INCREMENT NOT NULL, record_id INT NOT NULL, payment_id INT NOT NULL, entry_id INT NOT NULL, account_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, amount NUMERIC(10, 2) NOT NULL, paid_after_payment NUMERIC(10, 2) NOT NULL, paid_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_1062973D4DFD750C (record_id), UNIQUE INDEX UNIQ_1062973D4C3A3BB (payment_id), UNIQUE INDEX UNIQ_1062973DBA364942 (entry_id), INDEX IDX_1062973D9B6B5FBA (account_id), UNIQUE INDEX uniq_expense_payment_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE workspace_expense_record (id INT AUTO_INCREMENT NOT NULL, expense_id INT NOT NULL, supplier_id INT DEFAULT NULL, supplier_name VARCHAR(255) DEFAULT NULL, vehicle_id INT DEFAULT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, version INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10, 2) NOT NULL, category VARCHAR(50) NOT NULL, description VARCHAR(1000) DEFAULT NULL, incurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', due_date DATE DEFAULT NULL COMMENT \'(DC2Type:date_immutable)\', timezone VARCHAR(64) NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_994E1C7EF395DB7B (expense_id), INDEX IDX_994E1C7E2ADD6D8C (supplier_id), UNIQUE INDEX uniq_expense_record_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE expense_payment_receipt ADD CONSTRAINT FK_1062973D4DFD750C FOREIGN KEY (record_id) REFERENCES workspace_expense_record (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE expense_payment_receipt ADD CONSTRAINT FK_1062973D4C3A3BB FOREIGN KEY (payment_id) REFERENCES paiement_depense (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE expense_payment_receipt ADD CONSTRAINT FK_1062973DBA364942 FOREIGN KEY (entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE expense_payment_receipt ADD CONSTRAINT FK_1062973D9B6B5FBA FOREIGN KEY (account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE workspace_expense_record ADD CONSTRAINT FK_994E1C7EF395DB7B FOREIGN KEY (expense_id) REFERENCES depense (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE workspace_expense_record ADD CONSTRAINT FK_994E1C7E2ADD6D8C FOREIGN KEY (supplier_id) REFERENCES fournisseur (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE fournisseur ADD bureau_id INT DEFAULT NULL, ADD workspace_request_key VARCHAR(80) DEFAULT NULL, ADD workspace_creation JSON DEFAULT NULL COMMENT \'(DC2Type:json)\'');
        $this->addSql('ALTER TABLE fournisseur ADD CONSTRAINT FK_369ECA3232516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_369ECA3232516FE2 ON fournisseur (bureau_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_supplier_workspace_request ON fournisseur (bureau_id, workspace_request_key)');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM expense_payment_receipt) OR EXISTS(SELECT 1 FROM workspace_expense_record) OR EXISTS(SELECT 1 FROM fournisseur WHERE bureau_id IS NOT NULL OR workspace_request_key IS NOT NULL OR workspace_creation IS NOT NULL) OR EXISTS(SELECT 1 FROM financial_account_entry WHERE kind='expense_payment')"),'Refusing to discard scoped supplier/expense/payment evidence.');
        $this->addSql('DROP TABLE expense_payment_receipt');$this->addSql('DROP TABLE workspace_expense_record');$this->addSql('ALTER TABLE fournisseur DROP FOREIGN KEY FK_369ECA3232516FE2');$this->addSql('DROP INDEX uniq_supplier_workspace_request ON fournisseur');$this->addSql('ALTER TABLE fournisseur DROP bureau_id, DROP workspace_request_key, DROP workspace_creation');
    }
}
