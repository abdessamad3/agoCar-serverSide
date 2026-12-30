<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Keep declared vehicle financing basis separate from bank table totals.
 */
final class Version20261230133941 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Preserve declared purchase and down-payment financing basis';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_financing ADD funding_basis JSON DEFAULT NULL COMMENT \'(DC2Type:json)\'');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_financing WHERE funding_basis IS NOT NULL)'), 'Refusing to discard recorded vehicle financing basis.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_financing DROP funding_basis');
    }
}
