<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Isolate identity uniqueness without deleting or merging existing customer records. */
final class Version20261220094446 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Scope customer identity uniqueness to its owning agency';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client
            DROP INDEX UNIQ_C74404553E122970, DROP INDEX UNIQ_C7440455ABE530DA, DROP INDEX UNIQ_C744045569DAB86A,
            ADD UNIQUE INDEX uniq_customer_agency_cin (bureau_id, cin),
            ADD UNIQUE INDEX uniq_customer_agency_passport (bureau_id, passeport),
            ADD UNIQUE INDEX uniq_customer_agency_license (bureau_id, permis_conduite)');
    }

    public function down(Schema $schema): void
    {
        foreach (['cin', 'passeport', 'permis_conduite'] as $column) {
            $this->abortIf((bool) $this->connection->fetchOne("SELECT EXISTS (SELECT 1 FROM client WHERE $column IS NOT NULL GROUP BY $column HAVING COUNT(*) > 1)"),
                'Refusing to collapse independent agency identities into global uniqueness.');
        }
        $this->addSql('ALTER TABLE client
            DROP INDEX uniq_customer_agency_cin, DROP INDEX uniq_customer_agency_passport, DROP INDEX uniq_customer_agency_license,
            ADD UNIQUE INDEX UNIQ_C74404553E122970 (permis_conduite),
            ADD UNIQUE INDEX UNIQ_C7440455ABE530DA (cin),
            ADD UNIQUE INDEX UNIQ_C744045569DAB86A (passeport)');
    }
}
