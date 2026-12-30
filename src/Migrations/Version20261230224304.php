<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve reviewed file attribution and immutable backfill execution evidence.
 */
final class Version20261230224304 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record private file origin and reviewed idempotent backfill executions';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE private_file_backfill (id INT AUTO_INCREMENT NOT NULL, company_id INT NOT NULL, file_id INT NOT NULL, request_key VARCHAR(100) NOT NULL, reviewed_request JSON NOT NULL COMMENT \'(DC2Type:json)\', file_evidence JSON NOT NULL COMMENT \'(DC2Type:json)\', actor_user_id INT NOT NULL, recorded_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_31A0C6E7979B1AD6 (company_id), INDEX IDX_31A0C6E793CB796C (file_id), UNIQUE INDEX uniq_file_backfill_key (company_id, request_key), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE private_file_backfill ADD CONSTRAINT FK_31A0C6E7979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE private_file_backfill ADD CONSTRAINT FK_31A0C6E793CB796C FOREIGN KEY (file_id) REFERENCES stored_private_file (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE stored_private_file ADD origin VARCHAR(40) DEFAULT \'upload\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM private_file_backfill)'), 'Refusing to discard reviewed file backfill history.');
        $this->abortIf((bool)$this->connection->fetchOne("SELECT EXISTS(SELECT 1 FROM stored_private_file WHERE origin<>'upload')"), 'Refusing to discard historical file-attribution provenance.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE private_file_backfill DROP FOREIGN KEY FK_31A0C6E7979B1AD6');
        $this->addSql('ALTER TABLE private_file_backfill DROP FOREIGN KEY FK_31A0C6E793CB796C');
        $this->addSql('DROP TABLE private_file_backfill');
        $this->addSql('ALTER TABLE stored_private_file DROP origin');
    }
}
