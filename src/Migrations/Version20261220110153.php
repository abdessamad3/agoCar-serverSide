<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Add an explicit optimistic version for unpriced workspace reservation requests. */
final class Version20261220110153 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add a nullable workspace reservation draft/version boundary';
    }

    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reservation ADD workspace_draft_version INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool) $this->connection->fetchOne('SELECT EXISTS (SELECT 1 FROM reservation WHERE workspace_draft_version IS NOT NULL)'),
            'Refusing to discard workspace request pricing/version safeguards.');
        $this->addSql('ALTER TABLE reservation DROP workspace_draft_version');
    }
}
