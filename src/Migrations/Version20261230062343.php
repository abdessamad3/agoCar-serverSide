<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Preserve immutable customer-approved fee source review evidence. */
final class Version20261230062343 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record customer-approved source allocation reviews without financial execution';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE credit_fee_allocation_review (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, customer_approved TINYINT(1) NOT NULL, request_snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', reviewed_proposal JSON NOT NULL COMMENT \'(DC2Type:json)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_297F88FEB83297E7 (reservation_id), UNIQUE INDEX uniq_credit_fee_review_key (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE credit_fee_allocation_review ADD CONSTRAINT FK_297F88FEB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM credit_fee_allocation_review)'), 'Refusing to discard customer-approved fee allocation reviews.');
        $this->addSql('ALTER TABLE credit_fee_allocation_review DROP FOREIGN KEY FK_297F88FEB83297E7');
        $this->addSql('DROP TABLE credit_fee_allocation_review');
    }
}
