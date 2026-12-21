<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Preserve explicit pre-delivery cancellation and unresolved fee evidence. */
final class Version20261221121224 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add retained scoped rental cancellation evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_cancellation (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, accepted_price_id INT DEFAULT NULL, confirmation_id INT DEFAULT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, source_version INT NOT NULL, initiator VARCHAR(20) NOT NULL, reason VARCHAR(1000) NOT NULL, original_status VARCHAR(30) NOT NULL, original_posted_total NUMERIC(10, 2) NOT NULL, assessment JSON NOT NULL COMMENT \'(DC2Type:json)\', cancelled_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_1FD96E31B83297E7 (reservation_id), INDEX IDX_1FD96E31CF2540D (accepted_price_id), INDEX IDX_1FD96E316BACE54E (confirmation_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_cancellation ADD CONSTRAINT FK_1FD96E31B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_cancellation ADD CONSTRAINT FK_1FD96E31CF2540D FOREIGN KEY (accepted_price_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_cancellation ADD CONSTRAINT FK_1FD96E316BACE54E FOREIGN KEY (confirmation_id) REFERENCES rental_confirmation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_cancellation)'), 'Refusing to discard cancellation or pending fee evidence.');
        $this->addSql('ALTER TABLE rental_cancellation DROP FOREIGN KEY FK_1FD96E31B83297E7');
        $this->addSql('ALTER TABLE rental_cancellation DROP FOREIGN KEY FK_1FD96E31CF2540D');
        $this->addSql('ALTER TABLE rental_cancellation DROP FOREIGN KEY FK_1FD96E316BACE54E');
        $this->addSql('DROP TABLE rental_cancellation');
    }
}
