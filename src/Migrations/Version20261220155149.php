<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Add explicit company/agency policy governance and retained change history. */
final class Version20261220155149 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add versioned rental policies, delegation bounds and policy audit history';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE agency_rental_policy (id INT AUTO_INCREMENT NOT NULL, bureau_id INT NOT NULL, policy_values JSON NOT NULL COMMENT \'(DC2Type:json)\', version INT NOT NULL, UNIQUE INDEX UNIQ_8BEB9BA032516FE2 (bureau_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE rental_policy (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, platform_values JSON NOT NULL COMMENT \'(DC2Type:json)\', company_values JSON NOT NULL COMMENT \'(DC2Type:json)\', delegation JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', version INT NOT NULL, UNIQUE INDEX UNIQ_C0531171979B1AD6 (company_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE rental_policy_change (id INT AUTO_INCREMENT NOT NULL, actor_user_id INT NOT NULL, company_id INT NOT NULL, bureau_id INT DEFAULT NULL, scope VARCHAR(20) NOT NULL, reason VARCHAR(1000) NOT NULL, before_state JSON NOT NULL COMMENT \'(DC2Type:json)\', after_state JSON NOT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX idx_rental_policy_history_scope (company_id, bureau_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE agency_rental_policy ADD CONSTRAINT FK_8BEB9BA032516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE rental_policy ADD CONSTRAINT FK_C0531171979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        foreach (['rental_policy_change', 'agency_rental_policy', 'rental_policy'] as $table) {
            $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM '.$table.')'),
                'Refusing to discard rental policy settings or history.');
        }
        $this->addSql('ALTER TABLE agency_rental_policy DROP FOREIGN KEY FK_8BEB9BA032516FE2');
        $this->addSql('ALTER TABLE rental_policy DROP FOREIGN KEY FK_C0531171979B1AD6');
        $this->addSql('DROP TABLE agency_rental_policy');
        $this->addSql('DROP TABLE rental_policy');
        $this->addSql('DROP TABLE rental_policy_change');
    }
}
