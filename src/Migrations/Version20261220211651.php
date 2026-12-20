<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain scoped contact history and explicit customer decisions. */
final class Version20261220211651 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable scoped rental follow-up and customer decision evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_follow_up (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, accepted_price_id INT DEFAULT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, request_version INT NOT NULL, outcome VARCHAR(30) NOT NULL, notes VARCHAR(2000) DEFAULT NULL, occurred_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', next_follow_up_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_C45C5D93B83297E7 (reservation_id), INDEX IDX_C45C5D93CF2540D (accepted_price_id), INDEX idx_rental_follow_up_scope (bureau_id, reservation_id, id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_follow_up ADD CONSTRAINT FK_C45C5D93B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_follow_up ADD CONSTRAINT FK_C45C5D93CF2540D FOREIGN KEY (accepted_price_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_follow_up)'),
            'Refusing to discard call history or customer decisions.');
        $this->addSql('ALTER TABLE rental_follow_up DROP FOREIGN KEY FK_C45C5D93B83297E7');
        $this->addSql('ALTER TABLE rental_follow_up DROP FOREIGN KEY FK_C45C5D93CF2540D');
        $this->addSql('DROP TABLE rental_follow_up');
    }
}
