<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Add explicit company/agency access records; no legacy role is promoted automatically. */
final class Version20261219171454 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create scoped company memberships, agency role assignments and explicit permission overrides';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE agency_membership (id INT AUTO_INCREMENT NOT NULL, membership_id INT NOT NULL, bureau_id INT NOT NULL, roles JSON NOT NULL COMMENT \'(DC2Type:json)\', allowed_permissions JSON NOT NULL COMMENT \'(DC2Type:json)\', denied_permissions JSON NOT NULL COMMENT \'(DC2Type:json)\', active TINYINT(1) DEFAULT 1 NOT NULL, INDEX IDX_4B02A7271FB354CD (membership_id), INDEX IDX_4B02A72732516FE2 (bureau_id), UNIQUE INDEX uniq_agency_membership (membership_id, bureau_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE company_membership (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, utilisateur_id INT NOT NULL, owner TINYINT(1) DEFAULT 0 NOT NULL, active TINYINT(1) DEFAULT 1 NOT NULL, denied_permissions JSON NOT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_3B713B13979B1AD6 (company_id), INDEX IDX_3B713B13FB88E14F (utilisateur_id), UNIQUE INDEX uniq_company_membership (company_id, utilisateur_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE agency_membership ADD CONSTRAINT FK_4B02A7271FB354CD FOREIGN KEY (membership_id) REFERENCES company_membership (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agency_membership ADD CONSTRAINT FK_4B02A72732516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE company_membership ADD CONSTRAINT FK_3B713B13979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE company_membership ADD CONSTRAINT FK_3B713B13FB88E14F FOREIGN KEY (utilisateur_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM company_membership') > 0
            || (int) $this->connection->fetchOne('SELECT COUNT(*) FROM agency_membership') > 0,
            'Refusing to discard populated access records. Use a reviewed backup/restore procedure.');
        $this->addSql('ALTER TABLE agency_membership DROP FOREIGN KEY FK_4B02A7271FB354CD');
        $this->addSql('ALTER TABLE agency_membership DROP FOREIGN KEY FK_4B02A72732516FE2');
        $this->addSql('ALTER TABLE company_membership DROP FOREIGN KEY FK_3B713B13979B1AD6');
        $this->addSql('ALTER TABLE company_membership DROP FOREIGN KEY FK_3B713B13FB88E14F');
        $this->addSql('DROP TABLE agency_membership');
        $this->addSql('DROP TABLE company_membership');
    }
}
