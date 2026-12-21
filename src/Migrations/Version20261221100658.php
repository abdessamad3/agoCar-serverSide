<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain accepted-price history and backfill the explicit active agreement link. */
final class Version20261221100658 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add retained agreement revisions and explicit active accepted-price links';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_agreement_revision (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, previous_price_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, source_version INT NOT NULL, request_payload JSON NOT NULL COMMENT \'(DC2Type:json)\', before_state JSON NOT NULL COMMENT \'(DC2Type:json)\', after_state JSON NOT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_8130AA76B83297E7 (reservation_id), INDEX IDX_8130AA76C9FFDFE3 (previous_price_id), UNIQUE INDEX uniq_agreement_revision_source (reservation_id, source_version), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_agreement_revision ADD CONSTRAINT FK_8130AA76B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_agreement_revision ADD CONSTRAINT FK_8130AA76C9FFDFE3 FOREIGN KEY (previous_price_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD active_price_acceptance_id INT DEFAULT NULL');
        // The old reservation uniqueness still holds while existing evidence is linked.
        $this->addSql('UPDATE reservation r INNER JOIN rental_price_acceptance p ON p.reservation_id = r.id SET r.active_price_acceptance_id = p.id');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_42C84955F9DD1151 ON reservation (active_price_acceptance_id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955F9DD1151 FOREIGN KEY (active_price_acceptance_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_price_acceptance DROP INDEX UNIQ_B8003834B83297E7, ADD INDEX IDX_B8003834B83297E7 (reservation_id)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_agreement_revision)'), 'Refusing to discard agreement revision history.');
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_price_acceptance p LEFT JOIN reservation r ON r.id = p.reservation_id WHERE r.active_price_acceptance_id IS NULL OR r.active_price_acceptance_id <> p.id)'), 'Refusing to reinterpret inactive or multiple accepted agreements.');
        $this->addSql('ALTER TABLE rental_agreement_revision DROP FOREIGN KEY FK_8130AA76B83297E7');
        $this->addSql('ALTER TABLE rental_agreement_revision DROP FOREIGN KEY FK_8130AA76C9FFDFE3');
        $this->addSql('DROP TABLE rental_agreement_revision');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955F9DD1151');
        $this->addSql('DROP INDEX UNIQ_42C84955F9DD1151 ON reservation');
        $this->addSql('ALTER TABLE reservation DROP active_price_acceptance_id');
        $this->addSql('ALTER TABLE rental_price_acceptance DROP INDEX IDX_B8003834B83297E7, ADD UNIQUE INDEX UNIQ_B8003834B83297E7 (reservation_id)');
    }
}
