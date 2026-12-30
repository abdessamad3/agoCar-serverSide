<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Immutable noncash fee execution evidence. */
final class Version20261230065245 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retain approved credit-only cancellation fee execution proofs';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE credit_fee_allocation_execution (id INT AUTO_INCREMENT NOT NULL, review_id INT NOT NULL, cancellation_id INT NOT NULL, reservation_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, client_id INT NOT NULL, actor_user_id INT NOT NULL, source_version INT NOT NULL, request_key VARCHAR(80) NOT NULL, reason VARCHAR(1000) NOT NULL, reviewed_settlement JSON NOT NULL COMMENT \'(DC2Type:json)\', recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_D675A48C3E2E969B (review_id), UNIQUE INDEX UNIQ_D675A48C1C92F001 (cancellation_id), UNIQUE INDEX UNIQ_D675A48CB83297E7 (reservation_id), UNIQUE INDEX uniq_credit_fee_execution_key (company_id, bureau_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution ADD CONSTRAINT FK_D675A48C3E2E969B FOREIGN KEY (review_id) REFERENCES credit_fee_allocation_review (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution ADD CONSTRAINT FK_D675A48C1C92F001 FOREIGN KEY (cancellation_id) REFERENCES rental_cancellation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution ADD CONSTRAINT FK_D675A48CB83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM credit_fee_allocation_execution)'), 'Refusing to discard credit fee execution evidence.');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution DROP FOREIGN KEY FK_D675A48C3E2E969B');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution DROP FOREIGN KEY FK_D675A48C1C92F001');
        $this->addSql('ALTER TABLE credit_fee_allocation_execution DROP FOREIGN KEY FK_D675A48CB83297E7');
        $this->addSql('DROP TABLE credit_fee_allocation_execution');
    }
}
