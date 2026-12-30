<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve idempotent bank schedule update history.
 */
final class Version20261230133222 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable bank schedule update request keys';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_schedule_version ADD request_key VARCHAR(80) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_bank_schedule_request ON vehicle_bank_schedule_version (financing_id, request_key)');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_schedule_version WHERE request_key IS NOT NULL)'), 'Refusing to discard bank schedule update retry history.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX uniq_bank_schedule_request ON vehicle_bank_schedule_version');
        $this->addSql('ALTER TABLE vehicle_bank_schedule_version DROP request_key');
    }
}
