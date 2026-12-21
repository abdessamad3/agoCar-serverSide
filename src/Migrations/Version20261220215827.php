<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retain scoped confirmation evidence and restrict parent deletion. */
final class Version20261220215827 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable scoped rental confirmation evidence';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rental_confirmation (id INT AUTO_INCREMENT NOT NULL, reservation_id INT NOT NULL, accepted_price_id INT NOT NULL, customer_decision_id INT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT NOT NULL, source_version INT NOT NULL, reason VARCHAR(1000) NOT NULL, agreed_total NUMERIC(10, 2) NOT NULL, policy_snapshot JSON NOT NULL COMMENT \'(DC2Type:json)\', confirmed_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', UNIQUE INDEX UNIQ_AC2A2101B83297E7 (reservation_id), INDEX IDX_AC2A2101CF2540D (accepted_price_id), INDEX IDX_AC2A2101BEA55E31 (customer_decision_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE rental_confirmation ADD CONSTRAINT FK_AC2A2101B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_confirmation ADD CONSTRAINT FK_AC2A2101CF2540D FOREIGN KEY (accepted_price_id) REFERENCES rental_price_acceptance (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_confirmation ADD CONSTRAINT FK_AC2A2101BEA55E31 FOREIGN KEY (customer_decision_id) REFERENCES rental_follow_up (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM rental_confirmation)'),
            'Refusing to discard scoped rental confirmation evidence.');
        $this->addSql('ALTER TABLE rental_confirmation DROP FOREIGN KEY FK_AC2A2101B83297E7');
        $this->addSql('ALTER TABLE rental_confirmation DROP FOREIGN KEY FK_AC2A2101CF2540D');
        $this->addSql('ALTER TABLE rental_confirmation DROP FOREIGN KEY FK_AC2A2101BEA55E31');
        $this->addSql('DROP TABLE rental_confirmation');
    }
}
