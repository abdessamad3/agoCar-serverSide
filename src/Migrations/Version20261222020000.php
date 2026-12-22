<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222020000 extends AbstractMigration
{
    public function getDescription(): string {return 'Retain explicit noncash customer credit applications and balance projection';}
    public function isTransactional(): bool {return false;}
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE customer_credit ADD used_amount NUMERIC(10, 2) DEFAULT '0.00' NOT NULL, ADD usage_version INT DEFAULT 1 NOT NULL");
        $this->addSql("CREATE TABLE customer_credit_use (id INT AUTO_INCREMENT NOT NULL, credit_id INT NOT NULL, reservation_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, credit_version INT NOT NULL, accepted_price_id INT NOT NULL, confirmation_id INT NOT NULL, request_key VARCHAR(80) NOT NULL, amount NUMERIC(10,2) NOT NULL, available_after_use NUMERIC(10,2) NOT NULL, outstanding_after_use NUMERIC(10,2) NOT NULL, customer_approved TINYINT(1) NOT NULL, reason VARCHAR(1000) NOT NULL, recorded_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX idx_credit_use_credit (credit_id), INDEX idx_credit_use_rental (reservation_id), UNIQUE INDEX uniq_credit_use_request (bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE customer_credit_use ADD CONSTRAINT FK_CREDIT_USE_SOURCE FOREIGN KEY (credit_id) REFERENCES customer_credit (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE customer_credit_use ADD CONSTRAINT FK_CREDIT_USE_RENTAL FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
    }
    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM customer_credit_use) OR EXISTS(SELECT 1 FROM customer_credit WHERE used_amount<>0 OR usage_version<>1)'), 'Refusing to discard customer credit use evidence.');
        $this->addSql('DROP TABLE customer_credit_use');
        $this->addSql('ALTER TABLE customer_credit DROP used_amount, DROP usage_version');
    }
}
