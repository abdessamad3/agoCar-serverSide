<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preserve explicit installment payout allocation.
 */
final class Version20261230141940 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link actual vehicle bank payouts to selected installments';
    }

    public function isTransactional(): bool{return false;}

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_payment ADD installment_sequence INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf((bool)$this->connection->fetchOne('SELECT EXISTS(SELECT 1 FROM vehicle_bank_payment WHERE installment_sequence IS NOT NULL)'), 'Refusing to discard actual installment allocation.');
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE vehicle_bank_payment DROP installment_sequence');
    }
}
