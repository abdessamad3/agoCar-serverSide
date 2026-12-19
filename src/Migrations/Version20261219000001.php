<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Align the replayed V1 schema without dropping legacy contract data. */
final class Version20261219000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Align ORM metadata, bureau soft deletion and missing ownership foreign keys; preserve legacy contract history';
    }

    public function isTransactional(): bool
    {
        return false; // MariaDB implicitly commits ALTER TABLE.
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform, 'This migration requires MySQL/MariaDB.');

        // Check before any DDL. Never repair or delete historical rows implicitly.
        foreach ([['client', 'bureau_id', 'bureau'], ['bureau', 'manager_id', 'utilisateur'], ['paiement', 'reservation_id', 'reservation']] as [$table, $column, $parent]) {
            $orphans = $this->connection->fetchOne("SELECT COUNT(*) FROM `$table` t LEFT JOIN `$parent` p ON p.id = t.`$column` WHERE t.`$column` IS NOT NULL AND p.id IS NULL");
            $this->abortIf((int) $orphans > 0, "Resolve orphaned $table.$column references explicitly before applying this migration.");
        }

        $this->addSql("ALTER TABLE client CHANGE duplicate_resolved_at duplicate_resolved_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        $this->addSql("ALTER TABLE deuxieme_chauffeur CHANGE permis_delivre_le permis_delivre_le DATE DEFAULT NULL COMMENT '(DC2Type:date_immutable)', CHANGE date_naissance date_naissance DATE DEFAULT NULL COMMENT '(DC2Type:date_immutable)', CHANGE passeport_delivre_le passeport_delivre_le DATE DEFAULT NULL COMMENT '(DC2Type:date_immutable)'");
        $this->addSql("ALTER TABLE parametres_societe CHANGE telephones telephones JSON DEFAULT '[]' NOT NULL COMMENT '(DC2Type:json)'");

        if (!$schema->getTable('bureau')->hasColumn('deleted_at')) {
            $this->addSql("ALTER TABLE bureau ADD deleted_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
        }

        foreach ([
            ['client', 'FK_C744045532516FE2', 'FOREIGN KEY (bureau_id) REFERENCES bureau (id)'],
            ['bureau', 'FK_166FDEC4783E3463', 'FOREIGN KEY (manager_id) REFERENCES utilisateur (id) ON DELETE SET NULL'],
            ['paiement', 'FK_B1DC7A1EB83297E7', 'FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE SET NULL'],
        ] as [$table, $name, $definition]) {
            if (!$schema->getTable($table)->hasForeignKey($name)) {
                $this->addSql("ALTER TABLE `$table` ADD CONSTRAINT `$name` $definition");
            }
        }

        // Existing entity policy already uses SET NULL; make the database agree.
        $user = $schema->getTable('utilisateur');
        if ($user->hasForeignKey('FK_1D1C63B332516FE2')) {
            $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B332516FE2');
        }
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B332516FE2 FOREIGN KEY (bureau_id) REFERENCES bureau (id) ON DELETE SET NULL');

        foreach ([
            ['client', 'IDX_C7440455B46D723F', 'IDX_C7440455FD58C594'],
            ['vente', 'idx_vente_voiture', 'IDX_888A2A4C181A8BA'],
            ['vente', 'idx_vente_bureau', 'IDX_888A2A4C32516FE2'],
            ['vente', 'idx_vente_cree_par', 'IDX_888A2A4CFC29C013'],
            ['achat_voiture', 'idx_achat_voiture_voiture', 'IDX_228CE50181A8BA'],
            ['achat_voiture', 'idx_achat_voiture_fournisseur', 'IDX_228CE50670C757F'],
            ['contrat', 'UNIQ_60349993B83297E7', 'uniq_contrat_reservation'],
            ['parametres', 'uniq_parametres_bureau', 'UNIQ_1A79799D32516FE2'],
            ['error_log', 'idx_error_log_user', 'IDX_FCDF27A9A76ED395'],
            ['client_document', 'idx_client_document_client', 'IDX_F68FBAB319EB6921'],
        ] as [$table, $old, $new]) {
            if ($schema->getTable($table)->hasIndex($old) && !$schema->getTable($table)->hasIndex($new)) {
                $this->addSql("ALTER TABLE `$table` RENAME INDEX `$old` TO `$new`");
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Forward-only schema alignment: retain soft-delete/history data; use a reviewed restore for rollback.');
    }
}
