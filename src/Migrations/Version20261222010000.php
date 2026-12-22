<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Separate rental allocation from actual receipt and retain customer excess credit'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE rental_payment_receipt ADD allocated_amount NUMERIC(10, 2) NOT NULL, ADD retain_excess_as_credit TINYINT(1) DEFAULT 0 NOT NULL");
        $this->addSql('UPDATE rental_payment_receipt SET allocated_amount=amount');
        $this->addSql("CREATE TABLE customer_credit (id INT AUTO_INCREMENT NOT NULL, source_receipt_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, amount NUMERIC(10, 2) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', UNIQUE INDEX UNIQ_AD04B2AF57E8D9B2 (source_receipt_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE customer_credit ADD CONSTRAINT FK_CREDIT_SOURCE FOREIGN KEY (source_receipt_id) REFERENCES rental_payment_receipt (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM customer_credit) OR EXISTS (SELECT 1 FROM rental_payment_receipt WHERE allocated_amount<>amount OR retain_excess_as_credit<>0)'), 'Refusing to discard customer credit or receipt allocation evidence.');
        $this->addSql('DROP TABLE customer_credit');
        $this->addSql('ALTER TABLE rental_payment_receipt DROP allocated_amount, DROP retain_excess_as_credit');
    }
}
