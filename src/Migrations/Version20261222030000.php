<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222030000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain noncash credit restoration on reviewed cancellation';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE customer_credit_restoration (id INT AUTO_INCREMENT NOT NULL, credit_use_id INT NOT NULL, credit_id INT NOT NULL, cancellation_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, actor_user_id INT NOT NULL, credit_version INT NOT NULL, amount NUMERIC(10,2) NOT NULL, available_after_restoration NUMERIC(10,2) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', UNIQUE INDEX UNIQ_20795CECF0915DBC (credit_use_id), INDEX idx_credit_restore_credit (credit_id), INDEX idx_credit_restore_cancel (cancellation_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE customer_credit_restoration ADD CONSTRAINT FK_RESTORE_USE FOREIGN KEY (credit_use_id) REFERENCES customer_credit_use (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_restoration ADD CONSTRAINT FK_RESTORE_CREDIT FOREIGN KEY (credit_id) REFERENCES customer_credit (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_restoration ADD CONSTRAINT FK_RESTORE_CANCEL FOREIGN KEY (cancellation_id) REFERENCES rental_cancellation (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM customer_credit_restoration)'), 'Refusing to discard credit restoration history.');
        $this->addSql('DROP TABLE customer_credit_restoration');
    }
}
