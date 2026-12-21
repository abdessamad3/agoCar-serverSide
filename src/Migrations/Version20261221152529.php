<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain explicit fee approval/waiver and its independent debt source. */
final class Version20261221152529 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add scoped unpaid cancellation fee decisions';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_cancellation_fee_decision (id INT AUTO_INCREMENT NOT NULL, cancellation_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, source_version INT NOT NULL, client_id INT NOT NULL, vehicle_id INT NOT NULL, action VARCHAR(10) NOT NULL, reason VARCHAR(1000) NOT NULL, assessed_amount NUMERIC(10, 2) NOT NULL, approved_amount NUMERIC(10, 2) NOT NULL, decided_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_5F2F0011C92F001 (cancellation_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_cancellation_fee_decision ADD CONSTRAINT FK_5F2F0011C92F001 FOREIGN KEY (cancellation_id) REFERENCES rental_cancellation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_cancellation_fee_decision)'), 'Refusing to discard fee approval, waiver or debt evidence.');
        $this->addSql('ALTER TABLE rental_cancellation_fee_decision DROP FOREIGN KEY FK_5F2F0011C92F001');
        $this->addSql('DROP TABLE rental_cancellation_fee_decision');
    }
}
