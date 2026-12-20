<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain one immutable accepted-price snapshot per scoped request. */
final class Version20261220165249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retain immutable scoped rental price acceptance snapshots';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_price_acceptance (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, reason VARCHAR(1000) NOT NULL, snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', accepted_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_B8003834B83297E7 (reservation_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_price_acceptance ADD CONSTRAINT FK_B8003834B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_price_acceptance)'),
            'Refusing to discard accepted rental prices or evidence.');
        $this->addSql('ALTER TABLE rental_price_acceptance DROP FOREIGN KEY FK_B8003834B83297E7');
        $this->addSql('DROP TABLE rental_price_acceptance');
    }
}
