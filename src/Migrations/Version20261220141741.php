<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Explicit seasonal-rule ownership; existing rules remain unassigned for review. */
final class Version20261220141741 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add agency ownership/version to seasonal rules and prevent vehicle deletion widening a rule';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tarif_saisonnier
            DROP FOREIGN KEY FK_TARIF_SAISONNIER_VOITURE,
            ADD bureau_id INT DEFAULT NULL, ADD workspace_version INT DEFAULT 1 NOT NULL,
            ADD INDEX IDX_13FB3C0032516FE2 (bureau_id),
            ADD CONSTRAINT FK_13FB3C0032516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE RESTRICT,
            ADD CONSTRAINT FK_13FB3C00181A8BA FOREIGN KEY (voiture_id) REFERENCES voiture (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM tarif_saisonnier WHERE bureau_id IS NOT NULL)'),
            'Refusing to discard seasonal pricing ownership and version history.');
        $this->addSql('ALTER TABLE tarif_saisonnier
            DROP FOREIGN KEY FK_13FB3C0032516FE2, DROP FOREIGN KEY FK_13FB3C00181A8BA,
            DROP INDEX IDX_13FB3C0032516FE2, DROP bureau_id, DROP workspace_version,
            ADD CONSTRAINT FK_TARIF_SAISONNIER_VOITURE FOREIGN KEY (voiture_id) REFERENCES voiture (id) ON DELETE SET NULL');
    }
}
