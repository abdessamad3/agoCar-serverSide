<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222070000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain atomic same-agency account transfers and paired ledger evidence';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE financial_account_transfer (id INT AUTO_INCREMENT NOT NULL, source_account_id INT NOT NULL, target_account_id INT NOT NULL, outgoing_entry_id INT NOT NULL, incoming_entry_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, actor_user_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, amount NUMERIC(10, 2) NOT NULL, transferred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_26BCA336E7DF2E9E (source_account_id), INDEX IDX_26BCA336A987872B (target_account_id), UNIQUE INDEX UNIQ_26BCA33663998206 (outgoing_entry_id), UNIQUE INDEX UNIQ_26BCA336F4371B05 (incoming_entry_id), UNIQUE INDEX uniq_account_transfer_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA336E7DF2E9E FOREIGN KEY (source_account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA336A987872B FOREIGN KEY (target_account_id) REFERENCES financial_account (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA33663998206 FOREIGN KEY (outgoing_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE financial_account_transfer ADD CONSTRAINT FK_26BCA336F4371B05 FOREIGN KEY (incoming_entry_id) REFERENCES financial_account_entry (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM financial_account_transfer) OR EXISTS(SELECT 1 FROM financial_account_entry WHERE kind IN ('account_transfer_in','account_transfer_out'))"),'Refusing to discard account transfer evidence.');
        $this->addSql('DROP TABLE financial_account_transfer');
    }
}
